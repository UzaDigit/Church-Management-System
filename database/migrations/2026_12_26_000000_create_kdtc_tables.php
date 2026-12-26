<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counters', function (Blueprint $table) {
            $table->string('name', 40)->primary();
            $table->unsignedBigInteger('value')->default(0);
        });

        Schema::create('funds', function (Blueprint $table) {
            $table->id();
            $table->string('name_sw');
            $table->string('name_en');
            $table->unsignedBigInteger('goal')->default(0);
            $table->boolean('is_campaign')->default(false);     // shown with progress on the public page
            $table->boolean('is_open')->default(true);
            $table->timestamps();
        });

        // Amounts are whole Tanzanian shillings.
        Schema::create('contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payer_name')->nullable();           // guests, general offerings, deleted members
            $table->foreignId('fund_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('method', 30);
            $table->string('reference', 60)->nullable();
            $table->date('paid_on');
            $table->string('status', 20)->default('pending');   // pending, confirmed, rejected, voided
            $table->string('receipt_no', 20)->nullable()->unique();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'fund_id']);
            $table->index('paid_on');
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->foreignId('fund_id')->constrained()->restrictOnDelete();
            $table->string('description');
            $table->unsignedBigInteger('amount');
            $table->date('requested_on');
            $table->date('paid_on')->nullable();
            $table->string('status', 20)->default('requested'); // requested, approved, paid, rejected
            $table->string('reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'fund_id']);
        });

        Schema::create('weekly_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('weekday');             // 0 Sunday to 6 Saturday
            $table->string('start_time', 5);
            $table->string('title_sw');
            $table->string('title_en');
            $table->string('place_sw');
            $table->string('place_en');
            $table->timestamps();
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('title_sw');
            $table->string('title_en');
            $table->text('details_sw')->nullable();
            $table->text('details_en')->nullable();
            $table->date('starts_on');
            $table->boolean('month_only')->default(false);      // date not fixed yet, only the month is known
            $table->string('start_time', 5)->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_public')->default(false);
            $table->foreignId('weekly_session_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('cancelled')->default(false);
            $table->timestamps();
            $table->unique(['weekly_session_id', 'starts_on']);
            $table->index('starts_on');
        });

        Schema::create('activity_user', function (Blueprint $table) {
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('going')->default(false);
            $table->boolean('attended')->default(false);
            $table->primary(['activity_id', 'user_id']);
        });

        Schema::create('testimonies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20);
            $table->string('title', 100);
            $table->text('body');
            $table->string('name_display', 12)->default('first'); // first, full, anonymous
            $table->boolean('public_consent')->default(false);    // the member's choice
            $table->boolean('on_public_page')->default(false);    // the administrator's choice, needs consent
            $table->string('status', 20)->default('pending');     // pending, approved, rejected
            $table->timestamps();
            $table->index(['status', 'on_public_page']);
        });

        Schema::create('testimony_user', function (Blueprint $table) {
            $table->foreignId('testimony_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['testimony_id', 'user_id']);
        });

        Schema::create('prayer_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->string('visibility', 10)->default('team');    // team, all
            $table->boolean('answered')->default(false);
            $table->timestamps();
        });

        Schema::create('prayer_request_user', function (Blueprint $table) {
            $table->foreignId('prayer_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['prayer_request_id', 'user_id']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete(); // null = everyone
            $table->string('title', 120);
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('audit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);                         // text key, translated in lang/sw.json
            $table->string('subject')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['audit_entries', 'announcements', 'prayer_request_user', 'prayer_requests', 'testimony_user', 'testimonies', 'activity_user', 'activities', 'weekly_sessions', 'expenses', 'contributions', 'funds', 'counters'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
