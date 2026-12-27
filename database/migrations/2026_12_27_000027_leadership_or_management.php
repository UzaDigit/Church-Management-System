<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where the person is shown on the public page. The founder (is_head) has a place of their own.
        Schema::table('leaders', fn (Blueprint $table) => $table->string('team', 12)->default('management'));
    }

    public function down(): void { Schema::table('leaders', fn (Blueprint $table) => $table->dropColumn('team')); }
};
