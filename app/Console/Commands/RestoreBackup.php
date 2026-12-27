<?php

namespace App\Console\Commands;

use App\Models\Backup;
use App\Services\Backups;
use Illuminate\Console\Command;

class RestoreBackup extends Command
{
    protected $signature = 'kdtc:restore {file? : a downloaded backup; without it, the newest one the system knows} {--check : only see whether it can be read} {--yes : do not ask}';

    protected $description = 'Put back everything from a backup. What is in the database now is replaced';

    public function handle(Backups $backups): int
    {
        $path = $this->argument('file');
        if (! $path) {
            $row = Backup::where('ok', true)->latest('id')->first();
            if (! $row) {
                $this->error('There is no backup yet.');

                return self::FAILURE;
            }
            $backups->fetch($row, $path = tempnam(sys_get_temp_dir(), 'kdtc'));
        }
        if ($this->option('check')) {
            $n = 0;
            foreach ($backups->read($path) as $i => $line) {
                $i === 0 ? $this->info('Made '.$line['made']) : $n += array_is_list($line) ? 1 : 0;
            }
            $this->info("Can be read: $n records.");

            return self::SUCCESS;
        }
        if (! $this->option('yes') && ! $this->confirm('Everything in the database now is replaced by the backup. Go on?')) {
            return self::FAILURE;
        }
        foreach ($backups->restore($path) as $table => $n) {
            $this->line(str_pad($table, 32).$n);
        }
        $this->info('Everything is back. People log in again with their own passwords.');

        return self::SUCCESS;
    }
}
