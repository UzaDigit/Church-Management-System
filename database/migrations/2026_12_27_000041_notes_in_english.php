<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_weeks', function (Blueprint $table) {
            $table->string('title_en', 160)->nullable();   // empty: the Swahili one, or the usual topic
            $table->text('notes_en')->nullable();
        });
    }

    public function down(): void { Schema::table('class_weeks', fn (Blueprint $table) => $table->dropColumn(['title_en', 'notes_en'])); }
};
