<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where KDTC keeps its money: bank accounts, mobile money numbers and the cash box.
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);                       // for example CRDB Bank
            $table->string('method', 30);                      // one of config kdtc.payment_methods
            $table->string('holder', 120)->nullable();         // the name on the account
            $table->string('number', 60)->nullable();
            $table->string('note', 300)->nullable();           // branch, or how to pay
            $table->bigInteger('opening_balance')->default(0); // what it held on opening_on, before anything recorded here
            $table->date('opening_on');
            $table->boolean('for_giving')->default(true);      // members see it as a place to pay into
            $table->boolean('is_open')->default(true);
            $table->timestamps();
        });
        // Money moved from one account to another. It is neither income nor spending.
        Schema::create('account_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('to_id')->constrained('accounts')->restrictOnDelete();
            $table->bigInteger('amount');
            $table->date('moved_on');
            $table->string('reference', 60)->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('cancelled')->default(false);
            $table->timestamps();
        });
        Schema::table('contributions', fn (Blueprint $table) => $table->foreignId('account_id')->nullable()->constrained()->restrictOnDelete());   // received into
        Schema::table('expenses', fn (Blueprint $table) => $table->foreignId('account_id')->nullable()->constrained()->restrictOnDelete());        // paid from
    }

    public function down(): void
    {
        Schema::table('contributions', fn (Blueprint $table) => $table->dropConstrainedForeignId('account_id'));
        Schema::table('expenses', fn (Blueprint $table) => $table->dropConstrainedForeignId('account_id'));
        Schema::dropIfExists('account_moves');
        Schema::dropIfExists('accounts');
    }
};
