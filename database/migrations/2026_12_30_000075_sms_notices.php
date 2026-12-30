<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Notices by SMS, as by email: the member's own choice, the administrator's rule for one person, and the words of each (never of a code). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('wants_sms')->default(true);
            $table->string('sms_rule', 10)->nullable();        // always, never, or empty to follow the groups
        });
        Schema::table('sms_messages', function (Blueprint $table) {
            $table->string('text', 320)->nullable();
            $table->unsignedTinyInteger('parts')->default(1);  // what the company charges for
        });
    }

    public function down(): void
    {
        Schema::table('sms_messages', fn (Blueprint $table) => $table->dropColumn(['text', 'parts']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['wants_sms', 'sms_rule']));
    }
};
