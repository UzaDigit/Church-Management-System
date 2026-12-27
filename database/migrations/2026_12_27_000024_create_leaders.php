<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leaders', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('role_sw', 120);
            $table->string('role_en', 120);
            $table->text('bio_sw')->nullable();
            $table->text('bio_en')->nullable();
            $table->longText('photo')->nullable();                 // a small JPEG, base64: free hosting forgets files
            $table->unsignedBigInteger('photo_version')->nullable();
            $table->unsignedInteger('place')->default(0);
            $table->boolean('shown')->default(true);
            $table->timestamps();
        });
        DB::table('leaders')->insert(['name' => 'Eng. Kabenda Balete', 'role_sw' => 'Mwanzilishi wa huduma', 'role_en' => 'Ministry founder', 'place' => 1, 'shown' => true, 'created_at' => now(), 'updated_at' => now(),
            'bio_sw' => 'Alianzisha KDTC baada ya safari yake binafsi ya kuandika kitabu "Maisha ni Zaidi ya Chakula". Anawafundisha waamini kuishi kwa mtazamo wa Biblia na kuenenda katika kusudi la Mungu.',
            'bio_en' => 'He founded KDTC after a personal journey that began with writing his book "Maisha ni Zaidi ya Chakula" (Living Beyond Survival). He teaches believers to live by a biblical worldview and walk in God\'s purpose.']);
    }

    public function down(): void { Schema::dropIfExists('leaders'); }
};
