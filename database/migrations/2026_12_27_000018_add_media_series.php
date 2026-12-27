<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A teaching in parts: Baraka 1, 2, 3...
        Schema::create('media_series', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('description', 600)->nullable();
            $table->mediumText('thumb')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('resources', function (Blueprint $table) {
            $table->foreignId('series_id')->nullable()->constrained('media_series')->nullOnDelete();   // empty = stands alone
            $table->unsignedSmallInteger('part')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('resources', function (Blueprint $table) {
            $table->dropConstrainedForeignId('series_id');
            $table->dropColumn('part');
        });
        Schema::dropIfExists('media_series');
    }
};
