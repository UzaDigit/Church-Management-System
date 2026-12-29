<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Collection;

/** The Bibles that can be read inside KDTC. The text itself is in public/bible, one file for each book, and the browser reads it from there. */
class BibleText
{
    /** Every version, with whether members may choose it. */
    public static function all(): Collection
    {
        $on = Setting::read('bible_versions', ['on' => array_keys(array_filter(config('bible.versions'), fn ($v) => $v['on']))])['on'];

        return collect(config('bible.versions'))->map(fn ($v, $key) => ['key' => $key, 'on' => in_array($key, $on, true)] + $v)->values();
    }

    public static function open(): Collection { return self::all()->where('on', true)->values(); }

    /** The chapters of one book: each a list of [kind, [verse or 0, text], …], where 0 goes on with the verse before; h and d are headings. */
    public static function book(string $version, int $book): array { return json_decode(file_get_contents(public_path("bible/$version/$book.json")), true); }

    /** @return array<string, string> verse => text of one chapter */
    public static function verses(array $chapter): array
    {
        $out = [];
        $now = null;
        foreach ($chapter as $block) {
            if (in_array($block[0], ['h', 'd', 'b'], true)) {
                continue;
            }
            foreach (array_slice($block, 1) as [$n, $text]) {
                $now = $n ?: $now;
                $out[$now] = ($out[$now] ?? '').' '.$text;
            }
        }

        return array_map(fn ($t) => trim(preg_replace('/\s+/', ' ', $t)), $out);
    }

    /** All the words, in any order, as they are written or as the beginning of a longer word. Capitals and the kind of apostrophe do not matter. */
    public static function search(string $version, string $words): array
    {
        $plain = fn (string $t) => str_replace(['’', '‘'], "'", mb_strtolower($t));
        $all = array_filter(preg_split('/\s+/', $plain(trim($words))));
        $longest = collect($all)->sortByDesc(fn ($w) => mb_strlen($w))->first();
        $rows = [];
        $count = 0;
        $first = 1;
        foreach (config('bible.books') as $b => $book) {
            // Most books do not have the longest word at all, and then nothing has to be taken apart.
            if (str_contains($plain(file_get_contents(public_path("bible/$version/".($b + 1).'.json'))), $longest)) {
                foreach (self::book($version, $b + 1) as $c => $chapter) {
                    foreach (self::verses($chapter) as $v => $text) {
                        $low = $plain($text);
                        if (collect($all)->every(fn ($w) => preg_match('/(?<![\p{L}])'.preg_quote($w, '/').'/u', $low))) {
                            $count++;
                            count($rows) < 100 && $rows[] = ['chapter' => $first + $c, 'verse' => (string) $v, 'text' => $text];
                        }
                    }
                }
            }
            $first += $book[2];
        }

        return ['count' => $count, 'rows' => $rows];
    }
}
