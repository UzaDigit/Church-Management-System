<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** pre_open: null = nobody has pressed the switch, so the test before the class opens by itself some days before the class starts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_classes', function (Blueprint $table) {
            $table->boolean('pre_open')->nullable()->default(null)->change();
            $table->date('pre_told_on')->nullable();   // the students were told that it is open
        });
        DB::table('study_classes')->where('pre_open', true)->update(['pre_told_on' => now()->toDateString()]);
        DB::table('study_classes')->where('pre_open', false)->update(['pre_open' => null]);
    }

    public function down(): void
    {
        DB::table('study_classes')->whereNull('pre_open')->update(['pre_open' => false]);
        Schema::table('study_classes', function (Blueprint $table) {
            $table->boolean('pre_open')->default(false)->nullable(false)->change();
            $table->dropColumn('pre_told_on');
        });
    }
};
