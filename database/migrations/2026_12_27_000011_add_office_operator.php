<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The person at the office who ticks who came. An administrator appoints them. */
    public function up(): void
    {
        if (! DB::table('leaderships')->where('name_sw', 'Operator wa ofisi')->exists()) {
            DB::table('leaderships')->insert(['name_sw' => 'Operator wa ofisi', 'name_en' => 'Office operator', 'permissions' => json_encode(['attendance']), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('leaderships')->whereNull('key')->where('name_sw', 'Operator wa ofisi')->whereNotIn('id', DB::table('users')->whereNotNull('leadership_id')->select('leadership_id'))->delete();
    }
};
