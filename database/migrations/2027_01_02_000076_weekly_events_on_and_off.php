<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** An event of every week can be switched off and on again. One that was deleted stays only behind its past days. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('weekly_sessions', fn (Blueprint $table) => $table->boolean('removed')->default(false));
        Schema::table('activities', fn (Blueprint $table) => $table->boolean('paused')->default(false));   // off the calendar with its weekly event, and comes back with it
        DB::table('weekly_sessions')->where('is_open', false)->update(['removed' => true]);
    }

    public function down(): void
    {
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn('paused'));
        Schema::table('weekly_sessions', fn (Blueprint $table) => $table->dropColumn('removed'));
    }
};
