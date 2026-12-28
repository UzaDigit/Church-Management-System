<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_seen')->nullable();
            $table->string('chat_hours', 120)->nullable();          // when a leader can be reached, in their own words
            $table->boolean('chat_open')->default(true);            // a leader may say "not available now"
            $table->boolean('chat_photo')->default(false);          // members see the photo only when its owner allows it
            $table->boolean('chat_seen')->default(true);            // whether others see online and last seen
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 14);                             // direct, group, announcement
            $table->string('direct_key', 50)->nullable()->unique(); // "3-17": two people have one conversation
            $table->string('name', 100)->nullable();
            $table->string('description', 600)->nullable();
            $table->string('purpose', 30)->nullable();              // config/choices.php, groups
            $table->text('avatar')->nullable();
            $table->unsignedBigInteger('avatar_version')->nullable();
            $table->boolean('is_announcement_only')->default(false);
            $table->boolean('may_ask')->default(false);             // members see it and may ask to join
            $table->boolean('shows_history')->default(false);       // whether a new member sees what was written before
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reply_to_id')->nullable()->constrained('chat_messages')->nullOnDelete();
            $table->string('client_id', 40)->nullable();            // the same message sent twice by a weak network is kept once
            $table->string('type', 10)->default('text');            // text, image, voice, file, system
            $table->text('content')->nullable();
            $table->string('file_key', 120)->nullable();
            $table->string('file_name', 200)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->json('data')->nullable();                       // seconds, width, height; or the words of a system message
            $table->json('link')->nullable();
            $table->json('mentions')->nullable();
            $table->boolean('is_announcement')->default(false);
            $table->timestamp('pinned_at')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('deleted_at')->nullable();            // the words and the file are gone; the place stays
            $table->timestamps();
            $table->unique(['user_id', 'client_id']);
            $table->index(['conversation_id', 'id']);
            $table->index('updated_at');
        });

        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10)->default('member');          // leader, member
            $table->timestamp('muted_until')->nullable();           // no alerts for this person
            $table->timestamp('silenced_until')->nullable();        // may read, not write
            $table->unsignedBigInteger('from_message_id')->default(0);
            $table->unsignedBigInteger('last_read_message_id')->default(0);
            $table->unsignedBigInteger('last_delivered_message_id')->default(0);
            $table->unsignedBigInteger('alerted_message_id')->default(0);
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['conversation_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('message_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('chat_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reaction', 10);
            $table->timestamps();
            $table->unique(['message_id', 'user_id']);
        });

        Schema::create('message_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->nullable()->constrained('chat_messages')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();                       // who reports
            $table->foreignId('about_id')->nullable()->constrained('users')->nullOnDelete();               // who wrote it
            $table->string('reason', 30);
            $table->string('note', 500)->nullable();
            $table->json('copy');                                   // what the reporter chose to show, as it was then
            $table->string('status', 10)->default('open');          // open, done
            $table->string('action', 10)->nullable();               // none, delete, warn, remove
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['message_id', 'user_id']);
        });

        foreach (['chat_blocks' => ['user_id', 'blocked_id', 'users'], 'chat_requests' => ['user_id', 'conversation_id', 'conversations']] as $name => [$a, $b, $of]) {
            Schema::create($name, function (Blueprint $table) use ($a, $b, $of) {
                $table->id();
                $table->foreignId($a)->constrained()->cascadeOnDelete();
                $table->foreignId($b)->constrained($of)->cascadeOnDelete();
                $table->timestamps();
                $table->unique([$a, $b]);
            });
        }

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('hash', 64)->unique();
            $table->text('endpoint');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['push_subscriptions', 'chat_requests', 'chat_blocks', 'message_reports', 'message_reactions', 'conversation_participants', 'chat_messages', 'conversations'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['last_seen', 'chat_hours', 'chat_open', 'chat_photo', 'chat_seen']));
    }
};
