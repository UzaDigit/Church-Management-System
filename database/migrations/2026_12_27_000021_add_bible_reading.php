<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bible_plans', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->date('first_on');                                // the day they began
            $table->date('started_on');                              // the day the present calendar begins; later when it was set again
            $table->unsignedSmallInteger('days');
            $table->unsignedTinyInteger('times')->default(0);        // whole Bibles finished
            $table->date('finished_on')->nullable();
            $table->timestamps();
        });
        Schema::create('bible_reads', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('chapter');                 // 1 to 1189, see config/bible.php
            $table->date('read_on');
            $table->primary(['user_id', 'chapter']);
            $table->index('read_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bible_reads');
        Schema::dropIfExists('bible_plans');
    }
};
