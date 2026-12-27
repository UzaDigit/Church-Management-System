<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_details', function (Blueprint $table) {
            $table->string('ward', 120)->nullable();
            $table->string('street', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('member_details', fn (Blueprint $table) => $table->dropColumn(['ward', 'street']));
    }
};
