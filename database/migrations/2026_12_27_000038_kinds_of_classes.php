<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_classes', function (Blueprint $table) {
            $table->string('kind', 20)->default('journey');         // journey: Safari ya Kugundua Kusudi, ten weeks and a certificate; training; programme
            $table->text('about')->nullable();                      // why this class, shown to visitors
            $table->unsignedTinyInteger('lessons')->default(10);
            $table->unsignedTinyInteger('every')->default(7);       // days from one lesson to the next
        });
        // Who came to the lessons of a training or a programme. The journey uses lesson_progress, which leads to graduation.
        Schema::create('class_attendance', function (Blueprint $table) {
            $table->foreignId('class_week_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['class_week_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_attendance');
        Schema::table('study_classes', fn (Blueprint $table) => $table->dropColumn(['kind', 'about', 'lessons', 'every']));
    }
};
