<?php

namespace App\Support;

/** Swahili counts the hours from six: 19:00 is "1:00 usiku". The same as clock() in i18n.js. */
class Clock
{
    public static function swahili(string $time): string
    {
        [$h, $m] = array_map('intval', explode(':', $time));
        $part = $h >= 5 && $h < 12 ? 'asubuhi' : ($h >= 12 && $h < 16 ? 'mchana' : ($h >= 16 && $h < 19 ? 'jioni' : 'usiku'));

        return (($h + 6) % 12 ?: 12).':'.sprintf('%02d', $m).' '.$part;
    }
}
