<?php

namespace App\Support;

use App\Models\Setting;

/** The usual words of the ready classes: config/series.php, with what KDTC changed in System setup (setting 'series': key => lesson => field) on top. */
class Series
{
    public const KEYS = ['title_sw', 'title_en', 'verse', 'verse_en', 'about', 'about_en'];

    /** What KDTC changed. Asked for once in a request. */
    private static function changed(): array
    {
        app()->bound('series-changed') || app()->instance('series-changed', Setting::read('series'));

        return app('series-changed');
    }

    /** One lesson of a ready class, or null. 'renamed' = its topic is not the one written on the poster. */
    public static function lesson(?string $key, int $n): ?array
    {
        if (! $key || ! $came = config("series.classes.$key.lessons")[$n - 1] ?? null) {
            return null;
        }
        $came = array_combine(self::KEYS, $came);
        $now = array_replace($came, self::changed()[$key][$n] ?? []);

        return $now + ['renamed' => $now['title_sw'] !== $came['title_sw'] || $now['title_en'] !== $came['title_en']];
    }

    /** The short description of a week of the journey; its other words are in the table lessons. */
    public static function journeyAbout(int $week, bool $renamed): array
    {
        $came = $renamed ? [null, null] : config('series.journey')[$week - 1] ?? [null, null];

        return array_replace(['about' => $came[0], 'about_en' => $came[1]], self::changed()['journey'][$week] ?? []);
    }

    /** Keeps only what differs from the words that came with the system. $lessons: number => field => words. */
    public static function save(string $key, array $lessons): void
    {
        $mine = [];
        foreach ($lessons as $n => $words) {
            $came = $key === 'journey' ? array_combine(['about', 'about_en'], config('series.journey')[$n - 1]) : array_combine(self::KEYS, config("series.classes.$key.lessons")[$n - 1]);
            $mine[$n] = array_filter(array_intersect_key($words, $came), fn ($text, $field) => $text !== $came[$field], ARRAY_FILTER_USE_BOTH);
        }
        Setting::updateOrCreate(['key' => 'series'], ['value' => [$key => array_filter($mine)] + Setting::read('series')]);
        app()->forgetInstance('series-changed');
    }
}
