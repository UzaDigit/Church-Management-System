<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->string('verse_en', 120)->nullable();
            $table->boolean('own_topic')->default(false);   // renamed by KDTC, so the ready picture, which has the topic on it, no longer fits
        });
        foreach ([1 => 'Genesis 1:27', 'Isaiah 53:6', 'Luke 19:10', 'John 19:30', 'Romans 6:4', 'Romans 8:14', 'Romans 14:17', 'Ephesians 2:10', 'Hebrews 12:1–2', 'Revelation 21:3'] as $week => $verse) {
            DB::table('lessons')->where('week', $week)->update(['verse_en' => $verse]);
        }
    }

    public function down(): void { Schema::table('lessons', fn (Blueprint $table) => $table->dropColumn(['verse_en', 'own_topic'])); }
};
