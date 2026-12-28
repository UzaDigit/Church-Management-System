<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person in one conversation: their part in it, what they have read, and whether they want alerts. */
class Participant extends Model
{
    protected $table = 'conversation_participants';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['muted_until' => 'datetime', 'silenced_until' => 'datetime', 'joined_at' => 'datetime', 'from_message_id' => 'integer', 'last_read_message_id' => 'integer', 'last_delivered_message_id' => 'integer', 'alerted_message_id' => 'integer'];
    }

    public function user() { return $this->belongsTo(User::class); }

    public function conversation() { return $this->belongsTo(Conversation::class); }

    public function isMuted(): bool { return (bool) $this->muted_until?->isFuture(); }

    public function isSilenced(): bool { return (bool) $this->silenced_until?->isFuture(); }

    public function leads(): bool { return $this->role === 'leader'; }
}
