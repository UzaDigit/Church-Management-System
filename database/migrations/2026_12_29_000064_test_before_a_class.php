<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A test taken once before a class begins. It is compared with the first try of the test after the class, because later tries come with practice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_classes', fn (Blueprint $table) => $table->boolean('pre_open')->default(false));
        Schema::create('pre_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('sheet')->nullable();
            $table->unsignedTinyInteger('percent')->nullable();
            $table->json('result')->nullable();
            $table->dateTime('taken_at')->nullable();
            $table->timestamps();
            $table->unique(['study_class_id', 'user_id']);
        });
        Schema::table('test_results', function (Blueprint $table) {
            $table->unsignedTinyInteger('first')->nullable();
            $table->json('first_result')->nullable();
            $table->dateTime('first_at')->nullable();
        });
        DB::table('test_results')->where('tries', 1)->update(['first' => DB::raw('last'), 'first_result' => DB::raw('result'), 'first_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('test_results', fn (Blueprint $table) => $table->dropColumn(['first', 'first_result', 'first_at']));
        Schema::dropIfExists('pre_tests');
        Schema::table('study_classes', fn (Blueprint $table) => $table->dropColumn('pre_open'));
    }
};
