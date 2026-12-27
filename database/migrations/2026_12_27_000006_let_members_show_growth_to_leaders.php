<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The member's own choice. Checks taken before this question existed were promised to stay private, so they start as false.
        Schema::table('growth_checks', fn (Blueprint $table) => $table->boolean('for_leaders')->default(false));
    }

    public function down(): void
    {
        Schema::table('growth_checks', fn (Blueprint $table) => $table->dropColumn('for_leaders'));
    }
};
