<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Thursday online may carry the topic of the Sunday before it (App\Services\Topics). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('weekly_sessions', fn (Blueprint $table) => $table->unsignedTinyInteger('topic_from')->nullable());   // the weekday whose topic it repeats
        Schema::table('activities', function (Blueprint $table) {
            $table->string('topic_of', 30)->nullable();   // chosen for this day: own, event-5 or class-7; empty = by itself
            $table->string('topic', 30)->nullable();      // what it carries now: event-5 or class-7
        });
    }

    public function down(): void
    {
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn(['topic_of', 'topic']));
        Schema::table('weekly_sessions', fn (Blueprint $table) => $table->dropColumn('topic_from'));
    }
};
