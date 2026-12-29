<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Home groups of a region or a district, whose people agree each time where to meet, and the chat of each group. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_groups', function (Blueprint $table) {
            $table->string('region', 60)->nullable()->index();
            $table->string('district', 120)->nullable();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('weekday')->nullable()->change();   // null = the people agree each time
            $table->string('start_time', 5)->nullable()->change();
        });
        Schema::create('home_group_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('home_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('place', 200);
            $table->date('meets_on')->index();
            $table->string('start_time', 5);
            $table->string('note', 300)->nullable();
            $table->timestamp('chosen_at')->nullable();
            $table->date('reminded_on')->nullable();
            $table->timestamps();
        });
        Schema::create('home_group_plan_user', function (Blueprint $table) {
            $table->foreignId('home_group_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['home_group_plan_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_group_plan_user');
        Schema::dropIfExists('home_group_plans');
        Schema::table('home_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conversation_id');
            $table->dropIndex(['region']);
            $table->dropColumn(['region', 'district']);
        });
    }
};
