<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Every try of the test after a class, for the report. Before this only the first, the last and the best were kept. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->unsignedTinyInteger('percent');
            $table->boolean('passed');
            $table->dateTime('taken_at');
            $table->unique(['study_class_id', 'user_id', 'number']);
        });
        foreach (DB::table('test_results')->whereNotNull('first')->get() as $r) {
            $row = fn ($n, $percent, $at) => ['study_class_id' => $r->study_class_id, 'user_id' => $r->user_id, 'number' => $n, 'percent' => $percent, 'passed' => $n === (int) $r->tries && $r->passed_at !== null, 'taken_at' => $at];
            DB::table('test_attempts')->insert([$row(1, $r->first, $r->first_at), ...($r->tries > 1 ? [$row((int) $r->tries, $r->last, $r->updated_at)] : [])]);
        }
    }

    public function down(): void { Schema::dropIfExists('test_attempts'); }
};
