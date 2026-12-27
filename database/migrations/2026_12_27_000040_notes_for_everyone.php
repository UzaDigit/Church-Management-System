<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Visitors may read the notes of an open lesson, unless the teacher keeps them for the students.
    public function up(): void { Schema::table('class_weeks', fn (Blueprint $table) => $table->boolean('notes_private')->default(false)); }

    public function down(): void { Schema::table('class_weeks', fn (Blueprint $table) => $table->dropColumn('notes_private')); }
};
