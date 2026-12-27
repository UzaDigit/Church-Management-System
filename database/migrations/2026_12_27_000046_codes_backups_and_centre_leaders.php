<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Six digits sent to a person, to choose a new password or to show that the phone is theirs. Only a hash is kept.
        Schema::create('codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 20);
            $table->string('hash');
            $table->unsignedTinyInteger('tries')->default(0);
            $table->timestamp('expires_at');
            $table->timestamps();
        });
        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('to', 30);
            $table->string('event', 30);
            $table->string('status', 10);
            $table->string('problem', 300)->nullable();
            $table->timestamps();
            $table->index('created_at');
        });
        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->string('file', 120);
            $table->string('place', 10);                    // storage or disk
            $table->unsignedBigInteger('bytes')->default(0);
            $table->unsignedBigInteger('records')->default(0);
            $table->boolean('ok')->default(false);
            $table->string('problem', 300)->nullable();
            $table->timestamps();
        });
        // The number that was shown to be theirs. When the phone changes, the two differ and it must be shown again.
        Schema::table('users', fn (Blueprint $table) => $table->string('phone_checked', 30)->nullable());
        Schema::table('pledges', fn (Blueprint $table) => $table->date('reminded_on')->nullable());
        Schema::table('centres', fn (Blueprint $table) => $table->foreignId('leader_id')->nullable()->constrained('users')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('centres', fn (Blueprint $table) => $table->dropConstrainedForeignId('leader_id'));
        Schema::table('pledges', fn (Blueprint $table) => $table->dropColumn('reminded_on'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('phone_checked'));
        Schema::dropIfExists('backups');
        Schema::dropIfExists('sms_messages');
        Schema::dropIfExists('codes');
    }
};
