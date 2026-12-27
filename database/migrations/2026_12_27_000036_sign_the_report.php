<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who must sign a KDTC report, and the signature drawn on their own phone or computer. Reopening the report takes the signatures away.
        Schema::create('report_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('place');
            $table->string('name');                       // as it was when chosen or signed
            $table->string('role_sw', 80);
            $table->string('role_en', 80);
            $table->mediumText('image')->nullable();      // PNG in base64
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('asked_at')->nullable();    // the last reminder
            $table->timestamps();
            $table->unique(['period_report_id', 'user_id']);
        });
    }

    public function down(): void { Schema::dropIfExists('report_signatures'); }
};
