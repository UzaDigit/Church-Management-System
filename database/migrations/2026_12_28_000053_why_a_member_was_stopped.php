<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // users.status may now also be 'inactive': the account was closed because the person left. 'suspended' is for a time.
        Schema::table('users', function (Blueprint $table) {
            $table->string('status_reason', 300)->nullable();
            $table->date('status_on')->nullable();
        });
    }

    public function down(): void
    {
        Illuminate\Support\Facades\DB::table('users')->where('status', 'inactive')->update(['status' => 'suspended']);
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['status_reason', 'status_on']));
    }
};
