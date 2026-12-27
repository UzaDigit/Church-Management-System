<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['resources', 'media_series'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->mediumText('thumb_en')->nullable();   // the same picture with English words; empty when it has none
                $table->json('poster')->nullable();           // the scene and the words, for a picture made in the app, so that it can be changed
            });
        }
        // First pictures for what is in KDTC's library today. Anything else is left as it is.
        $file = database_path('posters/first.json');
        foreach (is_file($file) ? json_decode(file_get_contents($file), true) : [] as $p) {
            $read = fn (string $lang) => base64_encode(file_get_contents(database_path("posters/{$p['file']}-$lang.jpg")));
            DB::table($p['table'])->where('id', $p['id'])->where('title', $p['title'])->update(['thumb' => $read('sw'), 'thumb_en' => $read('en'), 'poster' => json_encode($p['poster'], JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['resources', 'media_series'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['thumb_en', 'poster']));
        }
    }
};
