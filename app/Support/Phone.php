<?php

namespace App\Support;

class Phone
{
    /** 0712 345 678, 255712345678 and +255 712 345 678 all become +255712345678. */
    public static function normalize(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '255'.substr($digits, 1);
        } elseif (strlen($digits) === 9) {
            $digits = '255'.$digits;
        }

        return '+'.$digits;
    }

    public static function valid(string $normalized): bool
    {
        return str_starts_with($normalized, '+255')
            ? (bool) preg_match('/^\+255\d{9}$/', $normalized)
            : (bool) preg_match('/^\+[1-9]\d{9,14}$/', $normalized);
    }
}
