<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name_sw');
            $table->string('name_en');
            // 'prayer' sees team-only prayer requests, 'programmes' manages every activity.
            $table->string('kind', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 20)->unique();
            $table->string('email')->nullable();
            $table->string('password');
            $table->boolean('must_change_password')->default(false);
            $table->string('region', 60)->nullable();
            $table->string('church')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('position', 20)->default('member');   // member, assistant, leader
            $table->string('role', 20)->default('member');       // member, leader, treasurer, admin
            $table->string('status', 20)->default('pending');    // pending, active, suspended
            $table->unsignedTinyInteger('weeks_completed')->default(0);
            $table->date('joined_on')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->index(['status', 'role']);
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('departments');
    }
};
