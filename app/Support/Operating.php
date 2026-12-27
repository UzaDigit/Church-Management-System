<?php

namespace App\Support;

use App\Models\Setting;

/** Numbers KDTC works by: config/operating.php, with the administrator's own on top (settings 'operating'). */
class Operating
{
    /** @return array<string, int|float> */
    public static function all(): array
    {
        if (! app()->bound('operating')) {
            $saved = Setting::read('operating');
            app()->instance('operating', array_map(fn ($r) => $r[1], config('operating')));
            app()->instance('operating', array_replace(app('operating'), array_intersect_key($saved, config('operating'))));
        }

        return app('operating');
    }

    public static function get(string $key): int|float { return self::all()[$key]; }

    /** @param array<string, int|float> $values */
    public static function save(array $values): void
    {
        $all = array_replace(Setting::read('operating'), $values);
        Setting::updateOrCreate(['key' => 'operating'], ['value' => $all]);
        app()->forgetInstance('operating');
    }

    /** The largest upload of each kind, and what may be uploaded. */
    public static function uploads(): array
    {
        return collect(config('kdtc.uploads'))->map(fn ($k, $kind) => ['max' => self::get("upload_$kind")] + $k)->all();
    }
}
