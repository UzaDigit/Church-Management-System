<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The budget of KDTC for one year: what each department asks for, line by line, and the main amount shared among them (budgets.amount). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_years', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->unsignedBigInteger('total')->nullable();   // empty: the main budget is the sum of the departments
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
        Schema::create('budget_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('draft');   // draft, sent, returned
            $table->json('lines');                            // [{ name, quantity, price }]
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('reason', 300)->nullable();        // why it was returned
            $table->foreignId('written_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['year', 'department_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_plans');
        Schema::dropIfExists('budget_years');
    }
};
