<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A place where people write to each other: two people (direct), a group, or the announcements of KDTC. */
class Conversation extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['avatar'];

    protected function casts(): array { return ['is_announcement_only' => 'boolean', 'may_ask' => 'boolean', 'shows_history' => 'boolean', 'avatar_version' => 'integer', 'last_message_id' => 'integer', 'archived_at' => 'datetime']; }

    public function participants() { return $this->hasMany(Participant::class); }

    public function messages() { return $this->hasMany(ChatMessage::class); }

    public function users() { return $this->belongsToMany(User::class, 'conversation_participants')->where('status', 'active'); }

    /** @return array<int, int> everyone in it whose account is active */
    public function people(): array { return $this->users()->pluck('users.id')->all(); }

    public function picture(): ?string { return $this->avatar_version ? "/api/chat/{$this->id}/picture?v={$this->avatar_version}" : null; }

    public function title(): string { return $this->type === 'announcement' ? __('KDTC announcements') : (string) $this->name; }
}
