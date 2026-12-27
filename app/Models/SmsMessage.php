<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One SMS that was sent, or tried. The words are not kept, because some hold a code. */
class SmsMessage extends Model
{
    protected $guarded = ['id'];

    public static function usedToday(): int { return static::where('created_at', '>=', now()->startOfDay())->count(); }
}
