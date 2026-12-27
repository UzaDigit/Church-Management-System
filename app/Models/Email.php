<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Email extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['items' => 'array']; }

    /** Those that used up the day's limit. A failed one did not. */
    public static function usedToday(): int { return static::where('created_at', '>=', now()->startOfDay())->whereIn('status', ['sent', 'sending'])->count(); }
}
