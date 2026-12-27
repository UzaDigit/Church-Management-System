<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The questions about a member: config/about.php, with the administrator's changes on top (settings 'about').
 * They may change the words, make a question needed, optional or off, and add, rename or switch off answers.
 * An answer that was switched off keeps its words, because some members may have given it.
 */
class About
{
    /** @return array<string, array> */
    public static function questions(): array
    {
        if (app()->bound('about-questions')) {
            return app('about-questions');
        }
        $saved = Setting::read('about');
        $all = [];
        foreach (config('about') as $key => $q) {
            $own = $saved[$key] ?? [];
            $q = array_replace($q, array_intersect_key($own, ['sw' => 1, 'en' => 1]));
            if (isset($own['ask']) && self::movable($key, $q)) {
                $q['need'] = $own['ask'] === 'need';
                // Someone under 18 always names a parent or guardian, so the next of kin can be optional but never off.
                $q['off'] = $own['ask'] === 'off' && ! str_starts_with($key, 'contact_');
            }
            if (isset($q['options'], $own['options'])) {
                foreach ($own['options'] as $option => $words) {
                    $q['options'][$option] = [$words['sw'], $words['en']];
                }
                $q['hide'] = array_keys(array_filter($own['options'], fn ($o, $option) => ($o['off'] ?? false) && $option !== 'u18', ARRAY_FILTER_USE_BOTH));   // under 18 brings the guardian question
            }
            $all[$key] = $q;
        }
        app()->instance('about-questions', $all);

        return $all;
    }

    /** Salvation is its own step, and the place goes with the region: both are always asked. */
    public static function movable(string $key, array $q): bool { return ! ($q['apart'] ?? $q['place'] ?? false); }

    public static function save(?array $changes): void
    {
        $changes ? Setting::updateOrCreate(['key' => 'about'], ['value' => $changes]) : Setting::where('key', 'about')->delete();
        app()->forgetInstance('about-questions');
    }
}
