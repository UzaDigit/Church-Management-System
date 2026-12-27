<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The link of a weekly session or a class serves all its days; one day or week may have its own.
        foreach (['weekly_sessions', 'activities', 'study_classes', 'class_weeks'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->string('meeting_url', 500)->nullable();
                if (in_array($name, ['study_classes', 'class_weeks'])) {
                    $table->string('start_time', 5)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['weekly_sessions', 'activities', 'study_classes', 'class_weeks'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(in_array($name, ['study_classes', 'class_weeks']) ? ['meeting_url', 'start_time'] : ['meeting_url']));
        }
    }
};
