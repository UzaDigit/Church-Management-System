<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatMessage extends Model
{
    public const REACTIONS = ['pray', 'heart', 'like', 'amen'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'link' => 'array', 'mentions' => 'array', 'is_announcement' => 'boolean', 'file_size' => 'integer', 'pinned_at' => 'datetime', 'edited_at' => 'datetime', 'deleted_at' => 'datetime'];
    }

    public function user() { return $this->belongsTo(User::class); }

    public function conversation() { return $this->belongsTo(Conversation::class); }

    public function replyTo() { return $this->belongsTo(self::class, 'reply_to_id'); }

    public function reactions() { return $this->hasMany(MessageReaction::class, 'message_id'); }

    public function scopeFull($query) { return $query->with(['user:id,name', 'replyTo.user:id,name', 'reactions']); }

    /** The same for everyone in the conversation, so that one copy can go to all of them at once. */
    public function present(): array
    {
        $gone = $this->deleted_at !== null;

        return [
            'id' => $this->id, 'c' => $this->conversation_id, 'user_id' => $this->user_id, 'name' => $this->user?->name, 'type' => $this->type, 'client_id' => $this->client_id,
            'text' => $gone ? null : $this->content, 'data' => $gone && $this->type !== 'system' ? null : $this->data, 'link' => $gone ? null : $this->link, 'mentions' => $this->mentions ?? [],
            'file' => $gone || ! $this->file_key ? null : ['name' => $this->file_name, 'size' => $this->file_size],
            'reply' => $this->replyTo ? ['id' => $this->replyTo->id, 'name' => $this->replyTo->user?->name, 'type' => $this->replyTo->type, 'deleted' => $this->replyTo->deleted_at !== null, 'text' => $this->replyTo->deleted_at ? null : mb_strimwidth((string) $this->replyTo->content, 0, 140, '…')] : null,
            'reactions' => $this->reactions->groupBy('reaction')->map(fn ($r) => $r->pluck('user_id')->all())->all() ?: (object) [],
            'announcement' => $this->is_announcement, 'pinned' => $this->pinned_at !== null, 'edited' => $this->edited_at !== null, 'deleted' => $gone, 'at' => $this->created_at->timestamp,
        ];
    }

    /** One line for the list of conversations. */
    public function short(): array
    {
        return ['id' => $this->id, 'user_id' => $this->user_id, 'name' => $this->user?->firstName(), 'type' => $this->type, 'deleted' => $this->deleted_at !== null, 'text' => $this->deleted_at ? null : mb_strimwidth((string) $this->content, 0, 120, '…'), 'data' => $this->type === 'system' ? $this->data : null, 'at' => $this->created_at->timestamp];
    }
}
