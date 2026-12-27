<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_details', function (Blueprint $table) {
            $table->string('saved_when', 7)->nullable();     // 2015 or 2015-06; many remember only the year
            $table->string('saved_ready', 10)->nullable();   // for someone not saved yet
        });
    }

    public function down(): void
    {
        Schema::table('member_details', fn (Blueprint $table) => $table->dropColumn(['saved_when', 'saved_ready']));
    }
};
