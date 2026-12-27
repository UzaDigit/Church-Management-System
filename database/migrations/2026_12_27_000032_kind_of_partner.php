<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('centres', function (Blueprint $table) {
            $table->string('kind', 14)->default('church');      // church, organisation
            $table->string('umbrella', 12)->nullable();         // PartnerApplication::UMBRELLAS
            $table->string('umbrella_name', 120)->nullable();
        });
        foreach (DB::table('partner_applications')->whereNotNull('centre_id')->get() as $a) {
            DB::table('centres')->where('id', $a->centre_id)->update(['kind' => $a->kind, 'umbrella' => $a->umbrella, 'umbrella_name' => $a->umbrella_name]);
        }
    }

    public function down(): void { Schema::table('centres', fn (Blueprint $table) => $table->dropColumn(['kind', 'umbrella', 'umbrella_name'])); }
};
