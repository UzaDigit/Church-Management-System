<?php

namespace App\Support;

/** Cuts the KDTC report down to the parts someone may read. Without the finances, no amount of money is left in any other part. */
class ReportParts
{
    private const ALWAYS = ['from', 'to', 'finished', 'made_on'];

    public static function all(): array { return array_keys(config('report')); }

    /** Known parts only, in the order of the report. */
    public static function clean(array $parts): array { return array_values(array_intersect(self::all(), $parts)); }

    public static function listed(): array
    {
        return collect(config('report'))->map(fn ($p, $key) => ['key' => $key, 'sw' => $p['sw'], 'en' => $p['en'], 'money' => $p['money'] ?? false])->values()->all();
    }

    /** @param array $report plain arrays, as OrganisationReportController::read gives them */
    public static function only(array $report, array $parts): array
    {
        $parts = self::clean($parts);
        $report['figures']['headline'] = self::headline($report['figures']);
        $take = fn (string $what) => collect($parts)->flatMap(fn ($p) => config("report.$p.$what", []))->flip()->all();
        $figures = array_intersect_key($report['figures'], $take('figures') + array_flip(self::ALWAYS));
        if (! in_array('finance', $parts, true)) {
            unset($figures['headline']['income'], $figures['headline']['spent'], $figures['headline']['closing']);
            if (isset($figures['projects'])) {
                $figures['projects'] = array_map(fn ($p) => array_diff_key($p, ['budget' => 1, 'spent' => 1, 'spent_all' => 1]), $figures['projects']);
            }
        }

        return ['figures' => $figures, 'texts' => array_intersect_key($report['texts'] ?: [], $take('texts')), 'parts' => $parts] + $report;
    }

    private static function headline(array $f): array
    {
        return ['active' => $f['members']['active'], 'joined' => $f['members']['joined'], 'graduated' => $f['members']['graduated'], 'held' => $f['activities']['held'],
            'special' => count($f['activities']['special']), 'projects' => count($f['projects']), 'partners' => isset($f['partners']) ? count($f['partners']['list']) : null,
            // Reports completed before these were counted have none.
            'mentored' => $f['together'][0]['cards'][0][2] ?? null, 'grouped' => $f['together'][1]['cards'][1][2] ?? null,
            'income' => $f['finance']['income'], 'spent' => $f['finance']['spent'], 'closing' => $f['finance']['closing']];
    }
}
