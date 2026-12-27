<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the leader of a department writes for one period. Once sent, it is part of the KDTC report of that period.
        Schema::create('department_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('number');
            $table->text('texts');                                  // JSON, keys of DepartmentReport::FIELDS
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('written_by')->nullable();
            $table->timestamp('sent_at')->nullable();               // null = still a draft
            $table->string('note', 500)->nullable();                // why it was given back
            $table->timestamps();
            $table->unique(['department_id', 'type', 'year', 'number']);
        });
    }

    public function down(): void { Schema::dropIfExists('department_reports'); }
};
