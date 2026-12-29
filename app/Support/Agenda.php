<?php

namespace App\Support;

/** How the time of one lesson is used, by KDTC's facilitator guides (config/agenda.php). */
class Agenda
{
    /** Below this many minutes the short form of the guide is used. */
    private const FULL_FROM = 200;

    public static function has(?string $key): bool { return $key !== null && config("agenda.$key") !== null; }

    /** The two lengths the guide knows, in minutes: the full lesson first. The journey's have its break in them. */
    public static function lengths(?string $key): array { return ! self::has($key) ? [] : ($key === 'journey' ? [220, 190] : [210, 180]); }

    /** @return array<int, array{min: int, sw: string, en: string}> */
    public static function of(?string $key, int $lesson, int $minutes): array
    {
        if (! self::has($key) || ! $parts = config("agenda.$key")[$lesson] ?? null) {
            return [];
        }
        $row = fn (int $min, string $sw, string $en) => compact('min', 'sw', 'en');
        $long = $minutes >= self::FULL_FROM ? 60 : 45;
        $exercise = array_pop($parts);

        return [$row(10, 'Kufungua na marejeo', 'Opening and review'), ...array_map(fn ($p) => $row(15, $p[0], $p[1]), $parts), $row(5, 'Muhtasari', 'Summary'),
            ...($key === 'journey' ? [$row(10, 'Mapumziko', 'Break')] : []), $row($long, "Zoezi: $exercise[0]", "Exercise: $exercise[1]"), $row($long, 'Maswali na hatua ya wiki', 'Questions and the step of the week')];
    }
}
