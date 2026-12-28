<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where an account was used from. The internet address itself is not kept, and a row goes after 90 days.
        Schema::create('logins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 6);                      // login, or visit: came back without logging in
            $table->string('city', 80)->nullable();
            $table->string('region', 80)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('device', 60)->nullable();
            $table->timestamp('created_at')->index();
            $table->index(['user_id', 'id']);
        });
        // Online and last seen are shown by themselves for everyone in the chat.
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('chat_seen'));
    }

    public function down(): void
    {
        Schema::dropIfExists('logins');
        Schema::table('users', fn (Blueprint $table) => $table->boolean('chat_seen')->default(true));
    }
};
