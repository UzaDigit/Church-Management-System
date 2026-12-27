<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row for each email the system sent or tried to send.
        Schema::create('emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('to', 190);
            $table->string('name', 160);
            $table->string('event', 40);
            $table->json('items');                              // [{sw, en, page}]
            $table->string('status', 10)->default('sending');   // sending, sent, failed, held (daily limit)
            $table->string('problem', 250)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->uuid('batch');                              // the same key when tried again, so nobody gets it twice
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index('created_at');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('wants_email')->default(true);      // the member's own choice
            $table->string('email_rule', 10)->nullable();       // the administrator's: always, never, or empty to follow the groups
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['wants_email', 'email_rule']));
        Schema::dropIfExists('emails');
    }
};
