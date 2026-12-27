<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('number', 40)->unique();       // KDTC/2026/PDJ/001, counted from 1 each year
            $table->string('name', 120);                  // as printed
            $table->date('awarded_on');
            $table->string('token', 40)->unique();        // the address the member opens it by, without signing in
            $table->timestamp('emailed_at')->nullable();
            $table->timestamp('whatsapp_at')->nullable();
            $table->timestamp('revoked_at')->nullable();  // graduation was corrected; the number is kept
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
