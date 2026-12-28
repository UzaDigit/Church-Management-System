<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Someone asks the administrators to look at a message. They see only what is in 'copy', never the rest of the conversation. */
class MessageReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['copy' => 'array', 'reviewed_at' => 'datetime']; }

    public function message() { return $this->belongsTo(ChatMessage::class, 'message_id'); }

    public function user() { return $this->belongsTo(User::class); }

    public function about() { return $this->belongsTo(User::class, 'about_id'); }

    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }

    /** Nobody judges a report about themselves, unless there is no other administrator. */
    public static function openFor(User $admin)
    {
        $alone = ! User::active()->where('role', 'admin')->whereKeyNot($admin->id)->exists();

        return static::query()->when(! $alone, fn ($q) => $q->where(fn ($q) => $q->whereNull('about_id')->orWhere('about_id', '!=', $admin->id)));
    }
}
