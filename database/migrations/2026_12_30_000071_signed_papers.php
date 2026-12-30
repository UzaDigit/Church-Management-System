<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Signatures drawn on reports other than the KDTC report (that one has report_signatures). App\Services\Papers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paper_signatures', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);          // statement, accounting, analytics, comparison
            $table->string('ref', 100);          // which one: its days, or the class
            $table->string('stamp', 64);         // of the figures that were signed; other figures, and the signature no longer holds
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('title_sw', 120)->nullable();
            $table->string('title_en', 120)->nullable();
            $table->string('place', 10);         // prepared, checked, approved
            $table->text('image');               // PNG, base64
            $table->timestamp('signed_at');
            $table->timestamps();
            $table->unique(['kind', 'ref', 'user_id']);
        });
    }

    public function down(): void { Schema::dropIfExists('paper_signatures'); }
};
