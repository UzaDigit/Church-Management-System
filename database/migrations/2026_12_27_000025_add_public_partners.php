<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What visitors read about a partner church. It stays when the application is deleted.
        Schema::table('centres', function (Blueprint $table) {
            $table->boolean('on_public_page')->default(false);      // only after the church agreed
            $table->text('logo')->nullable();                      // a small JPEG in base64
            $table->unsignedBigInteger('logo_version')->nullable();
            $table->string('place', 160)->nullable();
            $table->date('partner_since')->nullable();
            $table->unsignedInteger('church_members')->nullable();
            $table->text('about_sw')->nullable();
            $table->text('about_en')->nullable();
            $table->text('quote_sw')->nullable();
            $table->text('quote_en')->nullable();
            $table->string('quote_by', 160)->nullable();
            $table->string('website', 190)->nullable();
            $table->unsignedInteger('trained_before')->default(0);   // before this system
            $table->unsignedInteger('graduated_before')->default(0);
        });
        Schema::table('partner_applications', function (Blueprint $table) {
            $table->text('logo')->nullable();
            $table->boolean('may_show')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('centres', fn (Blueprint $table) => $table->dropColumn(['on_public_page', 'logo', 'logo_version', 'place', 'partner_since', 'church_members', 'about_sw', 'about_en', 'quote_sw', 'quote_en', 'quote_by', 'website', 'trained_before', 'graduated_before']));
        Schema::table('partner_applications', fn (Blueprint $table) => $table->dropColumn(['logo', 'may_show']));
    }
};
