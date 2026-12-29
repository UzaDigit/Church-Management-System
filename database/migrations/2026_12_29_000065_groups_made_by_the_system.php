<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** auto_region: the group the system made for this region. group_by_region: false for someone who left a group, so the system does not put them back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_groups', fn (Blueprint $table) => $table->string('auto_region', 60)->nullable()->unique());
        Schema::table('users', fn (Blueprint $table) => $table->boolean('group_by_region')->default(true));
    }

    public function down(): void
    {
        Schema::table('home_groups', function (Blueprint $table) {
            $table->dropUnique(['auto_region']);
            $table->dropColumn('auto_region');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('group_by_region'));
    }
};
