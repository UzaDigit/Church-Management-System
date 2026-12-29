<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The cover of a class, kept in programme_pictures as class-{id}. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_classes', fn (Blueprint $table) => $table->unsignedBigInteger('picture_version')->nullable());
    }

    public function down(): void
    {
        Schema::table('study_classes', fn (Blueprint $table) => $table->dropColumn('picture_version'));
    }
};
