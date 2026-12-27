<?php

namespace App\Console\Commands;

use App\Services\FileStorage;
use Illuminate\Console\Command;

class CheckStorage extends Command
{
    protected $signature = 'kdtc:storage-check';

    protected $description = 'Test the storage used for library uploads';

    public function handle(FileStorage $storage): int
    {
        if (! $storage->ready()) {
            $this->info('Library storage: not set up, links only.');

            return self::SUCCESS;
        }
        $works = rescue(fn () => $storage->check(), false);
        $works ? $this->info('Library storage: working.') : $this->error('Library storage: NOT working. Check the STORAGE_ values.');

        return $works ? self::SUCCESS : self::FAILURE;
    }
}
