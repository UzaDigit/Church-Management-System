<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\DeletedRecord;
use App\Services\Records;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** "All records": administrators only. */
class RecordController extends Controller
{
    public function __construct(private Records $records) {}

    public function index()
    {
        $this->records->clean();

        return ['types' => collect(config('records'))->map(fn ($r, $k) => ['key' => $k, 'sw' => $r['sw'], 'en' => $r['en'], 'count' => $this->records->query($k)->count(), 'switch' => isset($r['switch']), 'reason' => ($r['money'] ?? false) || ($r['reason'] ?? false),
            'fields' => collect($r['fields'])->map(fn ($f, $name) => ['name' => $name, 'kind' => $f[0], 'sw' => $f[1], 'en' => $f[2], 'need' => $f[3], 'from' => $f[4] ?? null])->values()])->values(), 'bin' => DeletedRecord::count()];
    }

    public function rows(Request $request, string $type)
    {
        $c = $this->config($type);
        $data = $request->validate(['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1', 'off' => 'nullable|boolean']);
        $words = mb_strtolower(trim($data['q'] ?? ''));
        $relations = collect([$c['title'], ...$c['sub']])->filter(fn ($x) => str_contains($x, ':'))->map(fn ($x) => explode(':', $x)[0])->unique()->all();
        $query = $this->within($this->records->query($type)->with($relations), $request, 'created_at', true)->when($words !== '', fn ($q) => $q->where(function ($q) use ($c, $words) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $words).'%';
            foreach ($c['search'] as $column) {
                $q->orWhereRaw("lower($column) like ? escape '!'", [$like]);
            }
            foreach ([$c['title'], ...$c['sub']] as $x) {
                if (str_contains($x, ':')) {
                    [$relation, $column] = explode(':', $x);
                    $q->orWhereHas($relation, fn ($q) => $q->whereRaw("lower($column) like ? escape '!'", [$like]));
                }
            }
            $q->when(! $c['search'] && ! str_contains($c['title'], ':'), fn ($q) => $q->orWhereRaw('1 = 1'));
        }));
        $rows = $query->orderByDesc($c['order'] ?? 'id')->orderByDesc('id')->paginate(30);

        return ['total' => $rows->total(), 'pages' => $rows->lastPage(), 'rows' => collect($rows->items())->map(fn ($row) => ['id' => $row->id, 'title' => $this->records->title($type, $row),
            'sub' => collect($c['sub'])->map(fn ($s) => str_contains($s, ':') ? $this->records->title($type, $row, $s) : $row->getRawOriginal($s))->map(fn ($v) => $v === null ? null : mb_substr((string) $v, 0, 60))->all(),
            'on' => $this->records->state($type, $row), 'values' => collect($c['fields'])->map(fn ($f, $name) => $f[0] === 'time' ? substr((string) $row->getRawOriginal($name), 0, 5) ?: null : $row->getRawOriginal($name))->all()]),
            'choices' => collect($c['fields'])->pluck(4)->filter()->unique()->mapWithKeys(fn ($table) => [$table => DB::table($table)->when($table === 'users', fn ($q) => $q->where('status', 'active'))->orderBy($table === 'users' ? 'name' : 'id')->get(in_array($table, ['users', 'accounts'], true) ? ['id', 'name'] : ['id', 'name_sw', 'name_en'])])];
    }

    public function update(Request $request, string $type, int $id)
    {
        $c = $this->config($type);
        abort_unless($c['fields'], 404);
        $rules = collect($c['fields'])->mapWithKeys(function ($f, $name) use ($type) {
            $rule = match ($f[0]) {
                'number' => ['integer', 'min:'.($name === 'amount' ? 1 : 0), 'max:100000000000'], 'date' => ['date_format:Y-m-d'], 'time' => ['date_format:H:i'], 'area' => ['string', 'max:12000'],
                'ref' => ['integer', Rule::exists($f[4], 'id')], default => str_contains($name, 'email') ? ['email', 'max:190'] : ['string', 'max:'.($type === 'users' && $name === 'name' ? 120 : 190)],
            };

            return ["values.$name" => [$f[3] ? 'required' : 'nullable', ...$rule]];
        })->all();
        $data = $request->validate($rules + ['values' => 'required|array:'.implode(',', array_keys($c['fields'])), 'reason' => $this->reason($c)]);
        $this->records->change($type, $this->records->find($type, $id), $data['values'], $data['reason'] ?? null);

        return $this->done(__('Saved'));
    }

    public function switch(Request $request, string $type, int $id)
    {
        $data = $request->validate(['on' => 'required|boolean', 'reason' => $this->reason($this->config($type))]);
        $this->records->switch($type, $this->records->find($type, $id), (bool) $data['on'], $data['reason'] ?? null);

        return $this->done($data['on'] ? __('It works again') : __('Suspended'));
    }

    public function destroy(Request $request, string $type, int $id)
    {
        $data = $request->validate(['reason' => $this->reason($this->config($type))]);
        $this->records->delete($type, $this->records->find($type, $id), $data['reason'] ?? null);

        return $this->done(__('Deleted. You can put it back from the bin within 30 days.'));
    }

    public function bin()
    {
        return ['rows' => DeletedRecord::latest('id')->limit(200)->get(['id', 'type', 'title', 'others', 'reason', 'deleted_by', 'created_at'])->map(fn ($b) => $b->only(['id', 'title', 'others', 'reason', 'deleted_by']) + ['type_sw' => config("records.{$b->type}.sw"), 'type_en' => config("records.{$b->type}.en"), 'day' => $b->created_at->toDateString(), 'until' => $b->created_at->addDays(DeletedRecord::DAYS)->toDateString()])];
    }

    public function restore(DeletedRecord $bin)
    {
        $this->records->restore($bin);

        return $this->done(__('Put back'));
    }

    public function forget(DeletedRecord $bin)
    {
        AuditEntry::record('Deleted for ever: '.config("records.{$bin->type}.en"), $bin->title);
        $this->records->forget($bin);

        return $this->done(__('Deleted for ever'));
    }

    /** Read only, for everyone. */
    public function history(Request $request)
    {
        $words = mb_strtolower(trim((string) ($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '')));

        return ['rows' => $this->within(AuditEntry::with('user:id,name'), $request, 'created_at', true)->when($words !== '', fn ($q) => $q->where(fn ($q) => $q->whereRaw('lower(action) like ?', ["%$words%"])->orWhereRaw('lower(subject) like ?', ["%$words%"])))->latest('id')->limit($request->from ? 500 : 150)->get()
            ->map(fn ($a) => ['id' => $a->id, 'action' => $a->action, 'subject' => $a->subject, 'details' => $a->details, 'by' => $a->user?->name, 'at' => $a->created_at->format('Y-m-d H:i')])];
    }

    private function config(string $type): array { return config("records.$type") ?? abort(404); }

    private function reason(array $c): array { return [($c['money'] ?? false) || ($c['reason'] ?? false) ? 'required' : 'nullable', 'string', 'max:300']; }
}
