<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_weeks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_class_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('week');
            $table->string('title', 160)->nullable();          // empty: the usual topic from lessons
            $table->string('verse', 120)->nullable();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();   // empty: the teacher of the class
            $table->date('held_on');
            $table->text('notes')->nullable();                 // notes and notices for the students
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['study_class_id', 'week']);
        });
        Schema::create('class_week_resource', function (Blueprint $table) {
            $table->foreignId('class_week_id')->constrained()->cascadeOnDelete();
            $table->foreignId('resource_id')->constrained()->cascadeOnDelete();
            $table->primary(['class_week_id', 'resource_id']);
        });
        // A student says they took a class; the teacher confirms it into lesson_progress.
        Schema::create('class_claims', function (Blueprint $table) {
            $table->foreignId('class_week_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['class_week_id', 'user_id']);
        });
        Schema::table('study_classes', fn (Blueprint $table) => $table->boolean('enrolling')->default(true));
        // Added inside a class: opened only by its students, once the week is active. Not listed in the library.
        Schema::table('resources', fn (Blueprint $table) => $table->boolean('for_class')->default(false));

        foreach (DB::table('study_classes')->get() as $class) {
            for ($week = 1; $week <= 10; $week++) {
                DB::table('class_weeks')->insert(['study_class_id' => $class->id, 'week' => $week, 'held_on' => date('Y-m-d', strtotime($class->starts_on.' +'.($week - 1).' weeks')), 'created_at' => now(), 'updated_at' => now(),
                    // weeks already marked were taught, so they stay open
                    'activated_at' => DB::table('lesson_progress')->where('study_class_id', $class->id)->where('week', $week)->exists() ? now() : null]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('resources', fn (Blueprint $table) => $table->dropColumn('for_class'));
        Schema::table('study_classes', fn (Blueprint $table) => $table->dropColumn('enrolling'));
        Schema::dropIfExists('class_claims');
        Schema::dropIfExists('class_week_resource');
        Schema::dropIfExists('class_weeks');
    }
};
