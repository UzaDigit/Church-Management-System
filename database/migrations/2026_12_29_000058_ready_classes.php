<?php

use App\Models\StudyClass;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A short description of each lesson, and the five ready classes of config/series.php, which wait for their dates. */
    public function up(): void
    {
        Schema::table('class_weeks', function (Blueprint $table) {
            $table->string('about', 600)->nullable();
            $table->string('about_en', 600)->nullable();
        });
        Schema::table('study_classes', fn (Blueprint $table) => $table->string('ready', 40)->nullable());   // key in config/series.php

        if (app()->runningUnitTests()) {
            return;
        }
        foreach (config('series.classes') as $key => $c) {
            if (DB::table('study_classes')->where('ready', $key)->orWhere('name', $c['name'])->exists()) {
                continue;
            }
            $id = DB::table('study_classes')->insertGetId(['ready' => $key, 'name' => $c['name'], 'name_en' => $c['name_en'], 'about' => $c['about'], 'about_en' => $c['about_en'], 'kind' => 'training',
                'lessons' => count($c['lessons']), 'every' => 7, 'starts_on' => StudyClass::LATER, 'is_open' => true, 'enrolling' => true, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($c['lessons'] as $i => $lesson) {
                DB::table('class_weeks')->insert(['study_class_id' => $id, 'week' => $i + 1, 'held_on' => date('Y-m-d', strtotime(StudyClass::LATER.' +'.($i * 7).' days')), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('class_weeks', fn (Blueprint $table) => $table->dropColumn(['about', 'about_en']));
        Schema::table('study_classes', fn (Blueprint $table) => $table->dropColumn('ready'));
    }
};
