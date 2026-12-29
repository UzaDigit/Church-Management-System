<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pictures of what KDTC did: one album for each event, or one of its own. The files are in the private storage under gallery/. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('albums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title_sw', 160);
            $table->string('title_en', 160);
            $table->string('about_sw', 2000)->nullable();
            $table->string('about_en', 2000)->nullable();
            $table->date('held_on')->index();
            $table->string('shown_to', 10)->default('draft');   // draft, members, public
            $table->timestamp('told_at')->nullable();           // members were told of it once
            $table->unsignedBigInteger('cover_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('album_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('album_id')->constrained()->cascadeOnDelete();
            $table->string('file_key', 120)->unique();          // the small one has the same name with -s
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('caption_sw', 300)->nullable();
            $table->string('caption_en', 300)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('album_photos');
        Schema::dropIfExists('albums');
    }
};
