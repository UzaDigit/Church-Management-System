<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every event is planned on its own date. topic: whose words and pictures it shares (event-5 or class-7); series: the first of those made together. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('weekly_sessions', fn (Blueprint $table) => $table->dropColumn('topic_from'));
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn('topic_of'));
        Schema::table('activities', fn (Blueprint $table) => $table->unsignedBigInteger('series')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('activities', fn (Blueprint $table) => $table->dropIndex(['series']));
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn('series'));
        Schema::table('activities', fn (Blueprint $table) => $table->string('topic_of', 30)->nullable());
        Schema::table('weekly_sessions', fn (Blueprint $table) => $table->unsignedTinyInteger('topic_from')->nullable());
    }
};
