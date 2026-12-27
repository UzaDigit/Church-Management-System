<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The class was ended by the clock once. If someone opens it again, the clock leaves it alone.
    public function up(): void { Schema::table('study_classes', fn (Blueprint $table) => $table->timestamp('clock_closed_at')->nullable()); }

    public function down(): void { Schema::table('study_classes', fn (Blueprint $table) => $table->dropColumn('clock_closed_at')); }
};
