<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resources', function (Blueprint $table) {
            $table->string('url', 500)->nullable()->change();   // empty when the file itself was uploaded
            $table->string('file_key', 120)->nullable();
            $table->string('file_name', 200)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->mediumText('thumb')->nullable();            // a small JPEG made from an uploaded video
        });
    }

    public function down(): void
    {
        Schema::table('resources', fn (Blueprint $table) => $table->dropColumn(['file_key', 'file_name', 'file_size', 'thumb']));
    }
};
