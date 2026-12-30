<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A member tells the leaders beforehand that they will miss a weekly session or a lesson of a class. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('activity_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('class_week_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('reason', 40);
            $table->string('note', 500)->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'activity_id']);
            $table->unique(['user_id', 'class_week_id']);
        });
    }

    public function down(): void { Schema::dropIfExists('absences'); }
};
