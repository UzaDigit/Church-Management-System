<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A member may have one certificate of the journey (no class) and one of each other class. Its words are kept as they were on the day. */
    public function up(): void
    {
        Schema::table('certificates', function (Blueprint $table) {
            $table->index('user_id', 'certificates_user_index');   // MySQL needs one for the foreign key
        });
        Schema::table('certificates', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
            $table->foreignId('study_class_id')->nullable()->constrained()->nullOnDelete();
            $table->string('design', 20)->default('journey');   // key in config/certificates.php
            $table->string('course', 160)->nullable();          // name of the class in Swahili
            $table->string('course_en', 160)->nullable();       // as printed
            $table->string('attended', 60)->nullable();         // "10 weeks"
            $table->unique(['user_id', 'study_class_id']);
        });
    }

    public function down(): void
    {
        Schema::table('certificates', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'study_class_id']);
            $table->dropConstrainedForeignId('study_class_id');
            $table->dropColumn(['design', 'course', 'course_en', 'attended']);
        });
    }
};
