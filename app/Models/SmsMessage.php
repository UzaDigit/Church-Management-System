<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One SMS that was sent, or tried. The words of a code are never kept. */
class SmsMessage extends Model
{
    protected $guarded = ['id'];

    public function user() { return $this->belongsTo(User::class); }

    /** What used up the day's limit, in SMS as the company counts them. A failed one did not. */
    public static function usedToday(): int { return (int) static::where('created_at', '>=', now()->startOfDay())->whereIn('status', ['sent', 'sending'])->sum('parts'); }
}
