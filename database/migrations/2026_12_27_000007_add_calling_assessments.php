<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row for each completed calling discovery. The questions and keys are in config/calling.php.
        Schema::create('calling_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('raw_answers');            // {"q1": 4, ...}
            $table->json('category_scores');        // {"apostolic": 87, ...}, percent
            $table->string('top_primary', 20)->index();
            $table->string('top_secondary', 20);
            $table->json('heart_tags');
            $table->json('ability_tags');
            $table->json('experience_tags');
            $table->timestamp('completed_at');
            $table->timestamps();
            $table->index(['user_id', 'completed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calling_assessments');
    }
};
