<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\Notice;
use App\Models\User;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Copies of everything in the database: one file, compressed, and locked with a key made from APP_KEY. Without the same APP_KEY nobody can
 * open it, so keep that key somewhere else too. The files of the library are in the storage already and are not in the copy.
 *
 * Inside: a first line about the copy, then {"t": table} followed by one line for each row.
 */
class Backups
{
    private const SKIP = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'codes', 'backups', 'password_reset_tokens'];

    private const MARK = "KDTC-BACKUP-1\n";

    private const PIECE = 65536;

    private const DAYS = 14;

    private const MONTHS = 6;

    public function __construct(private FileStorage $storage) {}

    /** Today's copy, unless it is there already. */
    public function daily(): void
    {
        if (! Backup::where('ok', true)->where('created_at', '>=', now()->startOfDay())->exists()) {
            $this->make();
        }
    }

    /** Makes a copy, puts it away, brings it back and counts the rows, so that "ok" means it can be read. */
    public function make(): Backup
    {
        $path = tempnam(sys_get_temp_dir(), 'kdtc');
        $back = tempnam(sys_get_temp_dir(), 'kdtc');
        $place = $this->storage->ready() ? 'storage' : 'disk';
        $row = Backup::create(['file' => 'backups/'.now()->format('Y-m-d-Hi').'-'.bin2hex(random_bytes(6)).'.kdtc', 'place' => $place]);
        try {
            $records = $this->write($path);
            $row->update(['bytes' => filesize($path), 'records' => $records]);
            $this->put($row, $path);
            $this->fetch($row, $back);
            $found = 0;
            foreach ($this->read($back) as $line) {
                $found += array_is_list($line) ? 1 : 0;
            }
            if ($found !== $records) {
                throw new RuntimeException("Found $found of $records records.");
            }
            $row->update(['ok' => true]);
            $this->tidy();
        } catch (\Throwable $e) {
            report($e);
            $row->update(['problem' => mb_strimwidth($e->getMessage(), 0, 300, '…')]);
            Notice::send(User::office(null), 'Today\'s backup was not made. Open the page to see why.', 'Nakala ya akiba ya leo haikutengenezwa. Fungua ukurasa uone sababu.', 'automation', 'backup', self: true);
        } finally {
            @unlink($path);
            @unlink($back);
        }

        return $row->fresh();
    }

    // ---------- Writing and reading the file ----------

    private function key(): string { return hash_hkdf('sha256', app('encrypter')->getKey(), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, 'kdtc-backup'); }

    /** @return array<int, string> every table that holds KDTC's records */
    private function tables(): array { return array_values(array_diff(Schema::getTableListing(Schema::getCurrentSchemaName(), false), self::SKIP)); }

    /** @return int how many rows went in */
    public function write(string $path): int
    {
        $file = fopen($path, 'wb');
        [$lock, $head] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key());
        fwrite($file, self::MARK.$head);
        $zip = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 6]);
        $waiting = '';
        $out = function (string $text, bool $end = false) use (&$waiting, &$lock, $zip, $file) {
            $waiting .= deflate_add($zip, $text, $end ? ZLIB_FINISH : ZLIB_NO_FLUSH);
            while (strlen($waiting) >= self::PIECE || $end) {
                $piece = substr($waiting, 0, self::PIECE);
                $waiting = substr($waiting, strlen($piece));
                $last = $end && $waiting === '';
                fwrite($file, sodium_crypto_secretstream_xchacha20poly1305_push($lock, $piece, '', $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE));
                if ($last) {
                    break;
                }
            }
        };
        $line = fn (array $x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)."\n";
        $count = 0;
        // One moment in time for all tables, although people go on working.
        $alone = DB::getDriverName() === 'pgsql' && DB::transactionLevel() === 0;
        DB::transaction(function () use ($out, $line, &$count, $alone) {
            $alone && DB::statement('set transaction isolation level repeatable read');
            $out($line(['kdtc' => 1, 'made' => now()->toIso8601String(), 'migrations' => DB::table('migrations')->orderBy('id')->pluck('migration')->all()]));
            foreach ($this->tables() as $table) {
                $columns = Schema::getColumnListing($table);
                $out($line(['t' => $table, 'c' => $columns]));
                $rows = in_array('id', $columns, true) ? DB::table($table)->lazyById(100) : DB::table($table)->get();
                foreach ($rows as $row) {
                    $row = (array) $row;
                    $out($line(array_map(fn ($c) => $row[$c], $columns)));
                    $count++;
                }
            }
            $out('', true);
        });
        fclose($file);

        return $count;
    }

    /** @return \Generator<int, array> each line of the copy */
    public function read(string $path): \Generator
    {
        $file = fopen($path, 'rb');
        if (fread($file, strlen(self::MARK)) !== self::MARK) {
            throw new RuntimeException('This is not a KDTC backup.');
        }
        $lock = sodium_crypto_secretstream_xchacha20poly1305_init_pull(fread($file, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $this->key());
        $zip = inflate_init(ZLIB_ENCODING_DEFLATE);
        $text = '';
        $end = false;
        while (! $end && ($piece = stream_get_contents($file, self::PIECE + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)) !== false && $piece !== '') {
            $open = sodium_crypto_secretstream_xchacha20poly1305_pull($lock, $piece);
            if ($open === false) {
                throw new RuntimeException('The backup cannot be opened: it is damaged, or APP_KEY is not the one it was made with.');
            }
            $end = $open[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            $text .= inflate_add($zip, $open[0], $end ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
            $lines = explode("\n", $text);
            $text = array_pop($lines);
            foreach ($lines as $l) {
                yield json_decode($l, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            }
        }
        fclose($file);
        if (! $end) {
            throw new RuntimeException('The backup is not complete.');
        }
    }

    // ---------- Putting everything back ----------

    /** Empties the tables and fills them from the copy, all or nothing. @return array<string, int> rows for each table */
    public function restore(string $path): array
    {
        $done = [];
        $sqlite = DB::getDriverName() === 'sqlite';
        // Everything is read once before anything is touched.
        foreach ($this->read($path) as $i => $line) {
            if ($i === 0 && ($new = array_diff($line['migrations'], DB::table('migrations')->pluck('migration')->all()))) {
                throw new RuntimeException('The backup is from a newer version of the system. Update the code first: '.implode(', ', $new));
            }
        }
        DB::transaction(function () use ($path, $sqlite, &$done) {
            $tables = $this->tables();
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('truncate table '.implode(', ', array_map(fn ($t) => '"'.$t.'"', $tables)).' restart identity cascade');
            } else {
                $sqlite && DB::statement('pragma defer_foreign_keys = on');
                foreach (array_reverse($this->order($tables)) as $t) {
                    DB::table($t)->delete();
                }
            }
            // Each table goes to a file of its own first, because one that others point to must be filled before them.
            $parts = [];
            $part = null;
            foreach ($this->read($path) as $i => $line) {
                if ($i === 0) {
                    continue;
                }
                if (isset($line['t'])) {
                    $part = tmpfile();
                    $parts[$line['t']] = ['columns' => $line['c'], 'file' => $part];
                } else {
                    fwrite($part, json_encode($line, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n");
                }
            }
            $filled = [];
            $later = [];
            foreach ($this->order($tables) as $t) {
                if (! isset($parts[$t])) {
                    continue;
                }
                // Links to a table that comes later, or to the same one, are put in at the end.
                $links = collect(Schema::getForeignKeys($t))->filter(fn ($f) => ! in_array($f['foreign_table'], $filled, true))->flatMap(fn ($f) => $f['columns'])->all();
                $keep = array_flip(Schema::getColumnListing($t));
                $n = 0;
                $batch = [];
                rewind($parts[$t]['file']);
                while (($l = fgets($parts[$t]['file'])) !== false) {
                    $row = array_intersect_key(array_combine($parts[$t]['columns'], json_decode($l, true)), $keep);
                    foreach ($links as $c) {
                        if (($row[$c] ?? null) !== null && isset($row['id'])) {
                            $later[] = [$t, $row['id'], $c, $row[$c]];
                            $row[$c] = null;
                        }
                    }
                    $batch[] = $row;
                    $n++;
                    if (count($batch) === 50) {
                        DB::table($t)->insert($batch);
                        $batch = [];
                    }
                }
                $batch && DB::table($t)->insert($batch);
                $filled[] = $t;
                $done[$t] = $n;
            }
            foreach ($later as [$t, $id, $c, $value]) {
                DB::table($t)->where('id', $id)->update([$c => $value]);
            }
            if (DB::getDriverName() === 'pgsql') {
                foreach ($filled as $t) {
                    if (Schema::hasColumn($t, 'id') && ($next = DB::selectOne('select pg_get_serial_sequence(?, ?) as s', ['"'.$t.'"', 'id'])->s)) {
                        DB::statement("select setval('$next', coalesce((select max(id) from \"$t\"), 0) + 1, false)");
                    }
                }
            }
        });

        return $done;
    }

    /** Tables in an order where each comes after those it points to, as far as possible. */
    private function order(array $tables): array
    {
        $needs = collect($tables)->mapWithKeys(fn ($t) => [$t => collect(Schema::getForeignKeys($t))->map(fn ($f) => ['to' => $f['foreign_table'], 'must' => collect(Schema::getColumns($t))->whereIn('name', $f['columns'])->contains('nullable', false)])->where('to', '!=', $t)->all()]);
        $done = [];
        while (count($done) < count($tables)) {
            $left = array_diff($tables, $done);
            $free = array_filter($left, fn ($t) => ! collect($needs[$t])->contains(fn ($n) => ! in_array($n['to'], $done, true)));
            // In a circle: one whose open links may stay empty for a moment.
            $free = $free ?: array_slice(array_filter($left, fn ($t) => ! collect($needs[$t])->contains(fn ($n) => $n['must'] && ! in_array($n['to'], $done, true))), 0, 1);
            if (! $free) {
                throw new RuntimeException('The tables point to each other in a circle.');
            }
            array_push($done, ...array_values($free));
        }

        return $done;
    }

    // ---------- Where the files are ----------

    private function put(Backup $row, string $path): void
    {
        if ($row->place === 'disk') {
            is_dir(dirname($this->disk($row))) || mkdir(dirname($this->disk($row)), 0700, true);
            copy($path, $this->disk($row)) || throw new RuntimeException('The file could not be written.');

            return;
        }
        $type = 'application/octet-stream';
        $answer = Http::timeout(120)->withBody(Utils::streamFor(fopen($path, 'rb')), $type)->put($this->storage->sign('PUT', $row->file, 900, [], ['content-type' => $type]));
        $answer->successful() || throw new RuntimeException('The storage refused the file ('.$answer->status().').');
    }

    public function fetch(Backup $row, string $to): void
    {
        if ($row->place === 'disk') {
            copy($this->disk($row), $to) || throw new RuntimeException('The file is not there.');

            return;
        }
        $answer = Http::timeout(120)->sink($to)->get($this->storage->sign('GET', $row->file, 900));
        $answer->successful() || throw new RuntimeException('The storage did not give the file back ('.$answer->status().').');
    }

    /** Where the administrator's browser takes the locked file from. */
    public function link(Backup $row): ?string { return $row->place === 'storage' ? $this->storage->sign('GET', $row->file, 300) : null; }

    public function disk(Backup $row): string { return storage_path('app/private/'.$row->file); }

    /** Keeps two weeks, and the first of each month for half a year. The newest good one always stays. */
    private function tidy(): void
    {
        $good = Backup::where('ok', true)->orderBy('id')->get();
        $months = $good->where('created_at', '>=', now()->subMonths(self::MONTHS))->groupBy(fn ($b) => $b->created_at->format('Y-m'))->map->first()->pluck('id');
        $keep = $good->where('created_at', '>=', now()->subDays(self::DAYS))->pluck('id')->concat($months)->push($good->last()?->id);
        foreach (Backup::whereNotIn('id', $keep)->where('created_at', '<', now()->subDays(self::DAYS))->get() as $old) {
            $old->place === 'disk' ? @unlink($this->disk($old)) : $this->storage->delete($old->file);
            $old->delete();
        }
    }
}
