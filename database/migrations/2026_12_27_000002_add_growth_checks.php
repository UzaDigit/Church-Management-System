<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A member's own reflection. Leaders never see one person's answers, only averages of five people or more.
        Schema::create('growth_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('taken_on');
            $table->text('answers');                       // JSON: {"word_1": 4, ...}, see config/growth.php
            $table->string('next_step', 500)->nullable();
            $table->boolean('shared')->default(false);     // the member lets their class teacher see it
            $table->timestamps();
            $table->index(['user_id', 'taken_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_checks');
    }
};
