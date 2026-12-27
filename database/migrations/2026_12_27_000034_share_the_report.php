<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which member may read which report, and which parts of it.
        Schema::create('report_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('parts');                                // JSON, keys of config/report.php
            $table->foreignId('shared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at')->nullable();           // the last time
            $table->timestamp('emailed_at')->nullable();
            $table->timestamp('whatsapp_at')->nullable();
            $table->timestamps();
            $table->unique(['period_report_id', 'user_id']);
        });
    }

    public function down(): void { Schema::dropIfExists('report_shares'); }
};
