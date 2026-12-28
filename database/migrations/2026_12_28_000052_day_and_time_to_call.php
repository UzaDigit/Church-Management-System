<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follow_ups', function (Blueprint $table) {
            $table->date('call_on')->nullable();        // with call_time 'chosen'
            $table->string('call_at', 5)->nullable();   // 16:30
        });
    }

    public function down(): void
    {
        Schema::table('follow_ups', fn (Blueprint $table) => $table->dropColumn(['call_on', 'call_at']));
    }
};
