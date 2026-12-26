<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditEntry extends Model
{
    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    public function user() { return $this->belongsTo(User::class); }

    public static function record(string $action, ?string $subject = null): void
    {
        static::create(['user_id' => auth()->id(), 'action' => $action, 'subject' => $subject]);
    }
}
