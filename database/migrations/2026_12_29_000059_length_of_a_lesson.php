<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** How many minutes each lesson of a class takes. Empty: the length in the facilitator guide, or unknown. */
    public function up(): void { Schema::table('study_classes', fn (Blueprint $table) => $table->unsignedSmallInteger('minutes')->nullable()); }

    public function down(): void { Schema::table('study_classes', fn (Blueprint $table) => $table->dropColumn('minutes')); }
};
