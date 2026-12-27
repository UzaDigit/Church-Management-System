<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->json('value');
            $table->timestamps();
        });
        // calling: a one-time gift that opens the full calling result
        Schema::table('contributions', fn (Blueprint $table) => $table->string('purpose', 20)->nullable()->index());
        // opened by an administrator without a gift
        Schema::table('users', fn (Blueprint $table) => $table->boolean('calling_open')->default(false));
        // finished while no gift was asked for, so it stays open
        Schema::table('calling_assessments', fn (Blueprint $table) => $table->boolean('is_open')->default(false));
    }

    public function down(): void
    {
        Schema::table('calling_assessments', fn (Blueprint $table) => $table->dropColumn('is_open'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('calling_open'));
        Schema::table('contributions', function (Blueprint $table) {
            $table->dropIndex(['purpose']);
            $table->dropColumn('purpose');
        });
        Schema::dropIfExists('settings');
    }
};
