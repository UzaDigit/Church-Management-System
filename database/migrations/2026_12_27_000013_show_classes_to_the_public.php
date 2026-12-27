<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kept apart from class_weeks, so that listing the weeks does not read the pictures.
        Schema::create('week_pictures', function (Blueprint $table) {
            $table->foreignId('class_week_id')->primary()->constrained()->cascadeOnDelete();
            $table->mediumText('data');
        });
        Schema::table('class_weeks', fn (Blueprint $table) => $table->unsignedInteger('picture_version')->default(0));
        // The class a visitor wanted when registering; they join it when approved.
        Schema::table('users', fn (Blueprint $table) => $table->foreignId('wants_class_id')->nullable()->constrained('study_classes')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('wants_class_id'));
        Schema::table('class_weeks', fn (Blueprint $table) => $table->dropColumn('picture_version'));
        Schema::dropIfExists('week_pictures');
    }
};
