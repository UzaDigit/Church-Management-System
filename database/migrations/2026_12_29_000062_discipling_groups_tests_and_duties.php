<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One person walks with another. Without a mentor, the disciple has asked for one and waits.
        Schema::create('mentorships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('disciple_id')->constrained('users')->cascadeOnDelete();
            $table->date('started_on')->nullable();
            $table->date('ended_on')->nullable()->index();
            $table->string('ended_why', 20)->nullable();
            $table->date('next_on')->nullable();
            $table->string('next_step', 300)->nullable();
            $table->date('reminded_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('mentor_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentorship_id')->constrained()->cascadeOnDelete();
            $table->date('met_on');
            $table->string('way', 20);
            $table->string('topic', 190);
            $table->text('prayer')->nullable();   // only for the two of them
            $table->string('next_step', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('home_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('leader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assistant_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('centre_id')->nullable()->constrained()->nullOnDelete();
            $table->string('area', 120);              // every member may see it
            $table->string('place', 200)->nullable(); // the house itself: only for those of the group
            $table->unsignedTinyInteger('weekday');
            $table->string('start_time', 5);
            $table->string('about', 600)->nullable();
            $table->boolean('is_open')->default(true);
            $table->date('reminded_on')->nullable();
            $table->timestamps();
        });
        Schema::create('home_group_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('home_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();   // one group for each person
            $table->timestamps();
        });
        Schema::create('home_group_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('home_group_id')->constrained()->cascadeOnDelete();
            $table->date('met_on');
            $table->boolean('held')->default(true);
            $table->string('topic', 190)->nullable();
            $table->unsignedSmallInteger('visitors')->default(0);
            $table->unsignedSmallInteger('saved')->default(0);
            $table->text('report')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['home_group_id', 'met_on']);
        });
        Schema::create('home_group_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('home_group_meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['home_group_meeting_id', 'user_id']);
        });

        // The test of a class, with questions from all its lessons. Empty: the ready questions of config/tests.php, if the class has them.
        Schema::table('study_classes', function (Blueprint $table) {
            $table->json('test')->nullable();
            $table->boolean('test_open')->default(false);
        });
        Schema::create('test_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('best')->default(0);   // percent
            $table->unsignedTinyInteger('last')->default(0);
            $table->unsignedSmallInteger('tries')->default(0);
            $table->json('sheet')->nullable();         // the questions drawn for the try under way: [[question, order of its answers], …]
            $table->dateTime('passed_at')->nullable();
            $table->json('result')->nullable();        // the last try, question by question
            $table->timestamps();
            $table->unique(['study_class_id', 'user_id']);
        });

        Schema::create('duties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->string('role', 30);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('note', 200)->nullable();
            $table->string('answer', 5)->nullable();   // yes or no; empty while they have not answered
            $table->string('reason', 200)->nullable();
            $table->date('reminded_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['activity_id', 'role', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['duties', 'test_results', 'home_group_attendance', 'home_group_meetings', 'home_group_user', 'home_groups', 'mentor_meetings', 'mentorships'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('study_classes', fn (Blueprint $table) => $table->dropColumn(['test', 'test_open']));
    }
};
