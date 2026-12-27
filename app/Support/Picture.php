<?php

namespace App\Support;

class Picture
{
    /** Checks a small JPEG sent by the browser as a data address. Returns it in base64, or null when it is not a JPEG. */
    public static function jpeg(?string $data): ?string
    {
        return $data && str_starts_with($data, 'data:image/jpeg;base64,') ? self::check(base64_decode(substr($data, 23), true)) : null;
    }

    public static function check(string|false|null $bytes): ?string
    {
        $size = $bytes ? @getimagesizefromstring($bytes) : false;

        return $size && $size[2] === IMAGETYPE_JPEG ? base64_encode($bytes) : null;
    }
}
