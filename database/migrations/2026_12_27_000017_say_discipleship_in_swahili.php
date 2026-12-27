<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NAMES = ['Discipleship ya Jumapili' => 'Uanafunzi wa Jumapili', 'Discipleship ya mtandaoni' => 'Uanafunzi wa mtandaoni'];

    public function up(): void { $this->rename(self::NAMES); }

    public function down(): void { $this->rename(array_flip(self::NAMES)); }

    private function rename(array $names): void
    {
        foreach ($names as $old => $new) {
            foreach (['weekly_sessions', 'activities'] as $table) {
                DB::table($table)->where('title_sw', $old)->update(['title_sw' => $new]);
            }
        }
    }
};
