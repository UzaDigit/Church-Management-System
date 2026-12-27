<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_classes', function (Blueprint $table) {
            $table->string('name_en', 120)->nullable();   // empty: the usual name is shown in English too
            $table->text('about_en')->nullable();
        });
        DB::table('study_classes')->where('name', 'Safari ya Kugundua Kusudi')->update(['name_en' => 'Purpose Discovery Journey']);
    }

    public function down(): void { Schema::table('study_classes', fn (Blueprint $table) => $table->dropColumn(['name_en', 'about_en'])); }
};
