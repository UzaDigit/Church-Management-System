<?php

namespace App\Services;

use App\Http\Controllers\AuthController;
use App\Models\Activity;
use App\Models\AuditEntry;
use App\Models\DeletedRecord;
use App\Models\Fund;
use App\Models\User;
use App\Models\WeeklySession;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Correcting, suspending and deleting any record in config/records.php. A deleted record goes to a bin with everything that goes with it
 * (found from the foreign keys of the database), and can be put back for thirty days. Every step is written in the history, which nobody can change.
 */
class Records
{
    public function __construct(private WeeklySchedule $schedule, private FileStorage $storage) {}

    public function query(string $type) { return config("records.$type.model")::withoutGlobalScope('suspended'); }

    public function find(string $type, int $id): Model { return $this->query($type)->findOrFail($id); }

    public function state(string $type, Model $row): ?bool
    {
        if (! $switch = config("records.$type.switch")) {
            return null;
        }
        [$column, $on, $off] = $switch;
        $value = $row->getAttribute($column);

        // Something in between, such as a member still waiting, has no switch.
        return $off === 'now' ? $value === null : ($value == $on ? true : ($value == $off || $value === 'inactive' ? false : null));
    }

    public function title(string $type, Model $row, ?string $from = null): string
    {
        $else = $from ? null : config("records.$type.else");
        $from ??= config("records.$type.title");
        [$relation, $column] = str_contains($from, ':') ? explode(':', $from) : [null, $from];

        return (string) ($relation ? $row->$relation?->$column : $row->$column) ?: (($else ? (string) $row->$else : '') ?: "#{$row->id}");
    }

    public function change(string $type, Model $row, array $values, ?string $reason): void
    {
        DB::transaction(function () use ($type, $row, $values, $reason) {
            if ($type === 'users') {
                $values['phone'] = AuthController::uniquePhone($values['phone'], $row->id);
            }
            $before = collect($row->getAttributes())->only(array_keys($values))->all();
            $type === 'weekly_sessions' ? $this->schedule->change($row, $values) : $row->update($values);
            $after = collect($row->getAttributes())->only(array_keys($values))->all();
            $changed = collect($after)->filter(fn ($v, $k) => (string) $v !== (string) ($before[$k] ?? ''))->map(fn ($v, $k) => [$before[$k] ?? null, $v])->all();
            $this->balanced($type);
            if ($changed) {
                AuditEntry::record('Corrected: '.config("records.$type.en"), $this->title($type, $row), $changed + ($reason ? ['reason' => $reason] : []));
            }
        });
    }

    public function switch(string $type, Model $row, bool $on, ?string $reason): void
    {
        $state = $this->state($type, $row);
        abort_if($state === null || $state === $on, 409, __('Already handled.'));
        $type === 'users' && $this->guardUser($row);
        [$column, $yes, $no] = config("records.$type.switch");
        DB::transaction(function () use ($type, $row, $on, $reason, $column, $yes, $no) {
            $row->forceFill([$column => $on ? $yes : ($no === 'now' ? now() : $no)] + ($type === 'users' ? ['status_reason' => $on ? null : $reason, 'status_on' => now()->toDateString()] : []))->save();
            if ($type === 'weekly_sessions') {
                // Its coming days leave the calendar, or come back.
                $on ? $this->schedule->fill(0, 371) : Activity::where('weekly_session_id', $row->id)->where('starts_on', '>=', now()->toDateString())->whereDoesntHave('people', fn ($q) => $q->where('activity_user.attended', true))->delete();
            }
            $this->balanced($type);
            AuditEntry::record(($on ? 'Activated: ' : 'Suspended: ').config("records.$type.en"), $this->title($type, $row), $reason ? ['reason' => $reason] : null);
        });
        if ($type === 'users' && ! $on) {
            AuthController::endSessions($row);
        }
    }

    public function delete(string $type, Model $row, ?string $reason): void
    {
        $type === 'users' && $this->guardUser($row);
        // Two gifts of one person look the same by name alone.
        $title = $this->title($type, $row).(config("records.$type.money") && $row->amount ? ', TZS '.number_format($row->amount) : '').($row->receipt_no ? ", {$row->receipt_no}" : '');
        DB::transaction(function () use ($type, $row, $reason, $title) {
            $table = $row->getTable();
            $data = ['rows' => [[$table, (array) DB::table($table)->where('id', $row->id)->lockForUpdate()->first()]], 'links' => []];
            $this->gather($table, [$row->id], $data);
            DeletedRecord::create(['type' => $type, 'title' => mb_strimwidth($title, 0, 250, '…'), 'others' => count($data['rows']) - 1, 'reason' => $reason, 'deleted_by' => auth()->user()?->name, 'data' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR))]);
            DB::table($table)->where('id', $row->id)->delete();
            $this->balanced($type);
            AuditEntry::record('Deleted: '.config("records.$type.en"), $title, $reason ? ['reason' => $reason] : null);
        });
    }

    public function restore(DeletedRecord $bin): void
    {
        try {
            DB::transaction(function () use ($bin) {
                $data = json_decode(Crypt::decryptString($bin->data), true);
                foreach ($data['rows'] as [$table, $row]) {
                    DB::table($table)->insert(array_intersect_key($row, array_flip(Schema::getColumnListing($table))));
                }
                foreach ($data['links'] as [$table, $column, $value, $ids]) {
                    DB::table($table)->whereIn('id', $ids)->whereNull($column)->update([$column => $value]);
                }
                $this->balanced($bin->type);
                AuditEntry::record('Put back: '.config("records.{$bin->type}.en"), $bin->title);
                $bin->delete();
            });
        } catch (QueryException $e) {
            report($e);
            abort(409, __('It cannot be put back: something it belonged to is gone, or another record now uses the same number.'));
        }
    }

    /** For ever, with the files it kept in the storage. */
    public function forget(DeletedRecord $bin): void
    {
        $data = rescue(fn () => json_decode(Crypt::decryptString($bin->data), true), ['rows' => []]);
        foreach ($data['rows'] as [$table, $row]) {
            if ($table === 'resources' && ($row['file_key'] ?? null) && $this->storage->ready()) {
                $this->storage->delete($row['file_key']);
            }
        }
        $bin->delete();
    }

    public function clean(): void
    {
        DeletedRecord::where('created_at', '<', now()->subDays(DeletedRecord::DAYS))->limit(50)->get()->each(fn ($bin) => $this->forget($bin));
    }

    // ---------- Rules ----------

    public function guardUser(User $user): void
    {
        abort_if($user->id === auth()->id(), 409, __('You cannot do this to your own account.'));
        abort_if($user->role === 'admin' && User::active()->where('role', 'admin')->whereKeyNot($user->id)->doesntExist(), 409, __('KDTC needs at least one administrator.'));
    }

    /** Money that was already spent cannot disappear from the fund it came from. */
    private function balanced(string $type): void
    {
        if (config("records.$type.money")) {
            foreach (Fund::all() as $fund) {
                abort_if($fund->balance() < 0, 409, __('This would leave the fund ":name" below zero, because its money was already spent.', ['name' => app()->isLocale('sw') ? $fund->name_sw : $fund->name_en]));
            }
        }
    }

    /** Rows that go with the deleted ones, parents before children, and rows that only lose their link. */
    private function gather(string $table, array $ids, array &$data): void
    {
        foreach ($this->pointing()[$table] ?? [] as [$from, $column, $rule]) {
            $rows = DB::table($from)->whereIn($column, $ids)->get();
            if ($rows->isEmpty()) {
                continue;
            }
            if ($rule === 'cascade') {
                foreach ($rows as $r) {
                    $data['rows'][] = [$from, (array) $r];
                }
                if (isset($rows[0]->id)) {
                    $this->gather($from, $rows->pluck('id')->all(), $data);
                }
            } elseif ($rule === 'set null') {
                foreach ($rows->groupBy($column) as $value => $some) {
                    isset($some[0]->id) && $data['links'][] = [$from, $column, $value, $some->pluck('id')->all()];
                }
            } else {
                $name = collect(config('records'))->first(fn ($r) => (new $r['model'])->getTable() === $from);
                abort(409, __('It is still used by :n other records (:what). Suspend it instead, or move them first.', ['n' => $rows->count(), 'what' => $name[app()->getLocale()] ?? $from]));
            }
        }
    }

    /** Which tables point to which, read once for each release. */
    private function pointing(): array
    {
        return Cache::rememberForever('foreign-keys-'.md5(implode(',', scandir(database_path('migrations')))), function () {
            $map = [];
            foreach (Schema::getTableListing(schemaQualified: false) as $table) {
                foreach (Schema::getForeignKeys($table) as $key) {
                    $map[$key['foreign_table']][] = [$table, $key['columns'][0], strtolower($key['on_delete'] ?? '')];
                }
            }

            return $map;
        });
    }
}
