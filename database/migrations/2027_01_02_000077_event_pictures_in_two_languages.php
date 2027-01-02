<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A poster has words on it, so an event may have one picture for Swahili and one for English (programme_pictures: weekly-3 and weekly-3-en). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['activities', 'weekly_sessions'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('picture_en_version')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['activities', 'weekly_sessions'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('picture_en_version'));
        }
        DB::table('programme_pictures')->where('of', 'like', '%-en')->delete();
    }
};
