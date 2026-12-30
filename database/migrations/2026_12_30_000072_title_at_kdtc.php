<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A person's title at KDTC, such as Executive Director. It says who they are; what they may do in the system is their leadership category. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('office_sw', 120)->nullable();
            $table->string('office_en', 120)->nullable();
        });
        Schema::table('report_signatures', function (Blueprint $table) {
            $table->string('title_sw', 120)->nullable();   // the title on the day of signing
            $table->string('title_en', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('report_signatures', fn (Blueprint $table) => $table->dropColumn(['title_sw', 'title_en']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['office_sw', 'office_en']));
    }
};
