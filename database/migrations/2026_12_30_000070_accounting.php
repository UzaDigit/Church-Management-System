<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the three accounting statements need besides contributions and expenses: the kind of each expense, where property came from, and debts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', fn (Blueprint $table) => $table->string('category', 40)->nullable()->index());   // config/choices.php expense_kinds; "property" is not a cost but something KDTC now owns
        Schema::table('assets', function (Blueprint $table) {
            $table->string('got', 10)->default('owned');                                   // owned (before the books), given, bought (with a recorded expense)
            $table->date('got_on')->nullable();
            $table->unsignedSmallInteger('life')->nullable();                              // years it serves; null = its value stays, like land
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();    // the payment it was bought with
        });
        Schema::create('debts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 5);                                                     // owe: KDTC must pay; due: others must pay KDTC
            $table->string('name', 160);
            $table->unsignedBigInteger('amount');
            $table->date('began_on');
            $table->date('due_on')->nullable();
            $table->foreignId('account_id')->nullable()->constrained()->restrictOnDelete();   // where the money went in or out; null: it existed before the books
            $table->string('note', 300)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('debt_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('debt_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->date('paid_on');
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_payments');
        Schema::dropIfExists('debts');
        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_id');
            $table->dropColumn(['got', 'got_on', 'life']);
        });
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn('category');
        });
    }
};
