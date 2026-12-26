<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('centres', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('church', 160)->nullable();
            $table->string('region', 60)->nullable();
            $table->string('contact', 160)->nullable();
            $table->boolean('is_open')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('centre_id')->nullable()->constrained()->nullOnDelete();
            $table->date('completed_on')->nullable();                 // finished the ten weeks
            $table->unsignedBigInteger('photo_version')->nullable();  // null = no photo
        });

        // Photos are small JPEGs kept in the database, because free hosting forgets files at every restart.
        Schema::create('photos', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->longText('data');
            $table->timestamps();
        });

        Schema::table('testimonies', function (Blueprint $table) {
            $table->boolean('show_photo')->default(false);            // the member's choice
            $table->unsignedBigInteger('photo_version')->nullable();  // the photo an administrator approved
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('week')->unique();
            $table->string('title_sw', 160);
            $table->string('title_en', 160);
            $table->string('verse', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('study_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('centre_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('starts_on');
            $table->boolean('is_open')->default(true);
            $table->timestamps();
        });

        Schema::create('study_class_user', function (Blueprint $table) {
            $table->foreignId('study_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['study_class_id', 'user_id']);
        });

        Schema::create('lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('week');
            $table->foreignId('study_class_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'week']);
        });

        Schema::create('resources', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('description', 600)->nullable();
            $table->string('url', 500);
            $table->string('kind', 20);                               // video, audio, document, book, link
            $table->unsignedTinyInteger('week')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('pledges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fund_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->date('pledged_on');
            $table->date('due_on');
            $table->boolean('cancelled')->default(false);
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->timestamps();
            $table->unique(['year', 'department_id']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 190);
            $table->string('details', 1000)->nullable();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->date('done_on')->nullable();
            $table->timestamps();
        });

        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 20);                             // absent, new, visit, encourage, other
            $table->string('note', 1000)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('outcome', 1000)->nullable();
            $table->date('done_on')->nullable();
            $table->timestamps();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->unsignedInteger('quantity')->default(1);
            $table->string('condition', 20)->default('good');         // good, repair, broken
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('value')->nullable();          // TZS, for all pieces
            $table->string('note', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('text_sw', 300);
            $table->string('text_en', 300);
            $table->string('page', 40);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at']);
        });

        DB::table('departments')->whereNull('kind')->where('name_en', 'Welfare')->update(['kind' => 'welfare']);
        DB::table('departments')->whereNull('kind')->where('name_en', 'Building Management')->update(['kind' => 'building']);
        DB::table('users')->where('weeks_completed', '>=', 10)->update(['completed_on' => now()->toDateString()]);
    }

    public function down(): void
    {
        foreach (['notices', 'assets', 'follow_ups', 'tasks', 'budgets', 'pledges', 'resources', 'lesson_progress', 'study_class_user', 'study_classes', 'lessons', 'photos'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('testimonies', fn (Blueprint $table) => $table->dropColumn(['show_photo', 'photo_version']));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('centre_id');
            $table->dropColumn(['completed_on', 'photo_version']);
        });
        Schema::dropIfExists('centres');
    }
};
