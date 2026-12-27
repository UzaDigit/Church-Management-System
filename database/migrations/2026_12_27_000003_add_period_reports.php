<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The organisation report: words written by leaders, and the figures as they were when it was completed.
        Schema::create('period_reports', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);                    // quarter, half, year
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('number');
            $table->longText('texts')->nullable();         // JSON
            $table->longText('figures')->nullable();       // JSON, only when completed
            $table->date('completed_on')->nullable();
            $table->string('completed_by')->nullable();
            $table->timestamps();
            $table->unique(['type', 'year', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('period_reports');
    }
};
