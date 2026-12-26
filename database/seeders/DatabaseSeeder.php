<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CoreSeeder::class);

        if (config('kdtc.demo')) {
            $this->call(DemoSeeder::class);
        }
    }
}
