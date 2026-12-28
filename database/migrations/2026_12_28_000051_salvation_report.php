<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Someone who is not a member may also ask for prayer at the end of the short journey.
        Schema::table('follow_ups', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('guest_name', 120)->nullable();
            $table->string('guest_phone', 20)->nullable();
            $table->string('guest_region', 60)->nullable();
            $table->string('call_time', 12)->nullable();    // FollowUp::TIMES
            $table->string('result', 12)->nullable();       // FollowUp::RESULTS, for salvation only
            $table->index(['reason', 'done_on']);
        });
        // Who finished the short journey. A visitor is only counted.
        Schema::create('journey_ends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('was_saved');                   // already saved when they finished it
            $table->date('ended_on')->index();
            $table->timestamps();
            $table->unique(['user_id', 'was_saved']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journey_ends');
        Illuminate\Support\Facades\DB::table('follow_ups')->whereNull('user_id')->delete();
        Schema::table('follow_ups', function (Blueprint $table) {
            $table->dropIndex(['reason', 'done_on']);
            $table->dropColumn(['guest_name', 'guest_phone', 'guest_region', 'call_time', 'result']);
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
    }
};
