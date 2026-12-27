<?php

namespace App\Console\Commands;

use App\Services\Daily;
use Illuminate\Console\Command;

class DailyWork extends Command
{
    protected $signature = 'kdtc:daily';

    protected $description = 'Reminders, the monthly report and the backup. Put it on a server\'s timer, once a night';

    public function handle(Daily $daily): int
    {
        $daily->run(again: true);
        $this->info('Done.');

        return self::SUCCESS;
    }
}
