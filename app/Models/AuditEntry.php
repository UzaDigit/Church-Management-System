<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditEntry extends Model
{
    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    public function user() { return $this->belongsTo(User::class); }

    protected function casts(): array { return ['details' => 'array']; }

    /** @param array|null $details [field => [before, after]], and 'reason' */
    public static function record(string $action, ?string $subject = null, ?array $details = null): void
    {
        static::create(['user_id' => auth()->id(), 'action' => $action, 'subject' => $subject === null ? null : mb_strimwidth($subject, 0, 250, '…'), 'details' => $details ?: null]);
    }
}
