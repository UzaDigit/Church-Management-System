<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_applications', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->nullable()->unique();
            // The church
            $table->string('church', 160);
            $table->string('denomination', 120);
            $table->string('registration_no', 80)->nullable();
            $table->unsignedSmallInteger('founded')->nullable();
            $table->unsignedInteger('members');
            $table->string('region', 60);
            $table->string('district', 80);
            $table->string('ward', 120);
            $table->string('website', 190)->nullable();
            // Its leader, and whoever KDTC talks to
            $table->string('pastor', 120);
            $table->string('pastor_phone', 30);
            $table->string('contact_name', 120);
            $table->string('contact_role', 80);
            $table->string('contact_phone', 30);
            $table->string('contact_email', 190)->nullable();
            // The centre
            $table->unsignedInteger('students');
            $table->unsignedInteger('seats');
            $table->unsignedSmallInteger('facilitators');
            $table->json('equipment');
            $table->string('days', 120);
            $table->date('start_on');
            $table->text('reason');
            $table->string('heard', 160)->nullable();
            // The answer
            $table->string('status', 10)->default('pending');   // pending, approved, declined
            $table->string('note', 500)->nullable();
            $table->foreignId('centre_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('terms_accepted_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('terms_accepted_at'));
        Schema::dropIfExists('partner_applications');
    }
};
