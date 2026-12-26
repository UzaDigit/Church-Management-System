<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /** A short message inside the app. $page is the name of the screen it opens. */
    public static function send(?int $userId, string $en, string $sw, string $page): void
    {
        if ($userId && $userId !== auth()->id()) {
            static::create(['user_id' => $userId, 'text_en' => mb_strimwidth($en, 0, 300, '…'), 'text_sw' => mb_strimwidth($sw, 0, 300, '…'), 'page' => $page]);
        }
    }
}
