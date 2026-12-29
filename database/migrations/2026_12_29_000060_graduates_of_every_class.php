<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Who graduated from which class. The journey keeps its own day on the member (users.completed_on), with the certificate. */
    public function up(): void
    {
        Schema::create('class_graduates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('lessons');   // how many were needed then
            $table->date('graduated_on');
            $table->timestamps();
            $table->unique(['study_class_id', 'user_id']);
        });
    }

    public function down(): void { Schema::dropIfExists('class_graduates'); }
};
