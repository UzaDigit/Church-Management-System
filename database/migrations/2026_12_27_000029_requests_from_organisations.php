<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_applications', function (Blueprint $table) {
            $table->string('purpose', 10)->default('partner');       // partner: to be a KDTC centre; training: one topic
            $table->string('kind', 14)->default('church');           // church, organisation
            $table->string('umbrella', 12)->nullable();              // PartnerApplication::UMBRELLAS
            $table->string('umbrella_name', 120)->nullable();        // when it is another one
            $table->string('topic', 160)->nullable();
        });
    }

    public function down(): void { Schema::table('partner_applications', fn (Blueprint $table) => $table->dropColumn(['purpose', 'kind', 'umbrella', 'umbrella_name', 'topic'])); }
};
