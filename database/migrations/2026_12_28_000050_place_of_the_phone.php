<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The place from the phone itself, only for members who allowed it. Rounded to about one kilometre: an area, not a house.
        Schema::table('logins', function (Blueprint $table) {
            $table->string('gps_town', 80)->nullable();
            $table->string('gps_region', 80)->nullable();
            $table->char('gps_country', 2)->nullable();
            $table->unsignedSmallInteger('gps_km')->nullable();     // how far that town is
            $table->decimal('gps_lat', 5, 2)->nullable();
            $table->decimal('gps_lng', 6, 2)->nullable();
        });
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('place_agreed_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('logins', fn (Blueprint $table) => $table->dropColumn(['gps_town', 'gps_region', 'gps_country', 'gps_km', 'gps_lat', 'gps_lng']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('place_agreed_at'));
    }
};
