<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The lists people choose from: config/choices.php, with the administrator's changes on top (settings 'choices').
 * What the system came with can be renamed, moved and switched off, never removed (unless the list is 'free'), so old records always have their words.
 */
class Choices
{
    public const TAGS = ['heart', 'abilities', 'experiences'];

    /** @return array<string, array<string, array{sw: string, en: string, off: bool}>> in the order they are shown */
    public static function all(): array
    {
        if (app()->bound('choices')) {
            return app('choices');
        }
        $saved = Setting::read('choices');
        $all = [];
        foreach (array_keys(config('choices')) as $list) {
            $items = [];
            foreach ($saved[$list] ?? [] as $row) {
                $items[$row['key']] = ['sw' => $row['sw'], 'en' => $row['en'], 'off' => $row['off'] && ! in_array($row['key'], config("choices.$list.fixed"), true)];
            }
            $all[$list] = $items && (config("choices.$list.free") ?? false) ? $items : $items + array_map(fn ($w) => ['sw' => $w[0], 'en' => $w[1], 'off' => false], self::start($list));
        }
        app()->instance('choices', $all);

        return $all;
    }

    /** What the system came with. @return array<string, array{0: string, 1: string}> */
    private static function start(string $list): array
    {
        return in_array($list, self::TAGS, true) ? array_map(fn ($t) => [$t['sw'], $t['en']], config("calling.tags.$list")) : config("choices.$list.items");
    }

    /** The keys that may be chosen now. $also: the one a record already has, which may stay. */
    public static function open(string $list, ?string $also = null): array
    {
        $open = array_keys(array_filter(self::all()[$list], fn ($i) => ! $i['off']));

        return $also !== null && isset(self::all()[$list][$also]) ? array_values(array_unique([...$open, $also])) : $open;
    }

    public static function word(string $list, ?string $key, ?string $lang = null): string { return self::all()[$list][$key][$lang ?? (app()->isLocale('sw') ? 'sw' : 'en')] ?? (string) $key; }

    /** For the screens: [list => [{key, sw, en, off}]]. A list, because Postgres and browsers do not promise the order of an object. */
    public static function present(): array { return array_map(fn ($items) => array_map(fn ($k) => ['key' => (string) $k] + $items[$k], array_keys($items)), self::all()); }

    /** The three groups of the calling discovery, as config('calling.tags') was. */
    public static function tags(): array { return array_intersect_key(self::all(), array_flip(self::TAGS)); }

    /** Which keys of a list are in records already. */
    public static function used(string $list): Collection
    {
        $keys = collect(array_keys(self::all()[$list]))->map(fn ($k) => (string) $k);

        return $keys->filter(fn ($k) => collect(config("choices.$list.used"))->contains(function ($place) use ($list, $k) {
            [$table, $column] = explode('.', $place);

            return (config("choices.$list.json") ?? false) ? DB::table($table)->whereJsonContains($column, $k)->exists() : DB::table($table)->where($column, $k)->exists();
        }))->values();
    }

    /** @param array<int, array{key: ?string, sw: string, en: ?string, off: bool}> $rows the whole list, in its new order */
    public static function save(string $list, array $rows): void
    {
        $c = config("choices.$list");
        $before = self::all()[$list];
        $keep = [];
        foreach ($rows as $i => $row) {
            $sw = trim($row['sw']);
            $en = trim($row['en'] ?? '') ?: $sw;
            $key = $row['key'] ?? null;
            if ($key === null) {
                // A new way of paying is stored by its name, because that is what the receipts show.
                $key = ($c['named'] ?? false) ? mb_substr($en, 0, 30) : 'x'.Str::lower(Str::random(8));
            } elseif (! isset($before[$key])) {
                throw ValidationException::withMessages(["items.$i.sw" => __('This list has changed. Open the page again.')]);
            }
            $same = fn ($k) => mb_strtolower($k['sw']) === mb_strtolower($sw) || mb_strtolower($k['en']) === mb_strtolower($en);
            if (isset($keep[$key]) || collect($keep)->contains($same)) {
                throw ValidationException::withMessages(["items.$i.sw" => __('This name is already in the list.')]);
            }
            $keep[$key] = ['key' => $key, 'sw' => $sw, 'en' => $en, 'off' => (bool) ($row['off'] ?? false)];
        }
        $gone = array_diff_key($before, $keep);
        if ((! ($c['free'] ?? false) && array_intersect_key($gone, self::start($list))) || self::used($list)->intersect(array_keys($gone))->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => __('One that is in use cannot be removed. Switch it off instead.')]);
        }
        foreach ($c['fixed'] as $key) {
            if ($keep[$key]['off'] ?? false) {
                throw ValidationException::withMessages(['items' => __('The system itself uses ":name", so it stays on.', ['name' => $keep[$key]['sw']])]);
            }
        }
        if (! array_filter($keep, fn ($k) => ! $k['off'])) {
            throw ValidationException::withMessages(['items' => __('Leave at least one switched on.')]);
        }
        $all = Setting::read('choices');
        $all[$list] = array_values($keep);
        Setting::updateOrCreate(['key' => 'choices'], ['value' => $all]);
        app()->forgetInstance('choices');
    }
}
