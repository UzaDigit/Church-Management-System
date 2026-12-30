<?php

namespace App\Http\Controllers;

use App\Documents\AnalyticsDocument;
use App\Documents\ReportDocument;
use App\Models\AuditEntry;
use App\Services\Analytics;
use App\Services\FinancialStatement;
use App\Services\Papers;
use App\Services\Sources;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /** One section of the advanced analytics, if this person may open it. */
    public function analytics(Request $request, string $section, Analytics $analytics)
    {
        [$from, $to] = $this->period($request);

        abort_unless(in_array($section, Analytics::open($request->user()), true), 403);

        return $analytics->build($section, $from, $to, $request->user());
    }

    /** The records behind one figure. */
    public function source(Request $request, string $kind, Sources $sources)
    {
        $data = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from', 'by' => 'nullable|array|max:4', 'by.*' => 'nullable|string|max:190']);

        return $sources->build($kind, array_map(fn ($v) => (string) $v, $data['by'] ?? []), CarbonImmutable::parse($data['from']), CarbonImmutable::parse($data['to']), $request->user());
    }

    /** All the sections this person may open, or some of them, in one Word or Excel file. */
    public function analyticsFile(Request $request, string $format, Analytics $analytics, AnalyticsDocument $document, Papers $papers)
    {
        [$from, $to] = $this->period($request);
        $may = Analytics::open($request->user());
        $asked = array_filter(explode(',', (string) $request->query('sections', '')));
        abort_if(array_diff($asked, $may), 403);
        $parts = [];
        foreach ($asked ? array_values(array_intersect($may, $asked)) : $may as $section) {
            // Through JSON, so every collection is a plain list.
            $parts[$section] = json_decode(json_encode($analytics->build($section, $from, $to, $request->user())), true);
        }
        $path = tempnam(sys_get_temp_dir(), 'kdtc');
        $signed = $papers->signed('analytics', $papers->ofAnalytics($parts));
        $format === 'docx' ? $document->docx($parts, $path, $signed) : $document->excel($parts, $path, $signed);
        AuditEntry::record('Downloaded analytics', "{$from->toDateString()} - {$to->toDateString()} (".implode(', ', array_keys($parts)).')');

        return response()->download($path, "KDTC-uchambuzi-{$from->toDateString()}-{$to->toDateString()}.$format", ['Content-Type' => $format === 'docx' ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** Monthly, quarterly, half-year and yearly financial report. */
    /** The figures of the administrator's first page for the chosen dates: the same as in the window that opens behind each. */
    public function overview(Request $request, Sources $sources)
    {
        [$from, $to] = $request->filled('from') ? $this->period($request) : [CarbonImmutable::create(2000), CarbonImmutable::today()];

        return collect(['income', 'spent', 'joined', 'visits'])->mapWithKeys(fn ($k) => [$k => $sources->build($k, [], $from, $to, $request->user())['figure']]);
    }

    public function statement(Request $request, FinancialStatement $statement, Papers $papers)
    {
        $s = $this->chosen($request, $statement);

        return $s + ['signatures' => $papers->signed('statement', $papers->ofStatement($s))];
    }

    public function statementCsv(Request $request, FinancialStatement $statement)
    {
        $data = $this->chosen($request, $statement);
        AuditEntry::record('Downloaded financial report', $data['from'].' - '.$data['to']);

        return $this->download($statement->rows($data), "kdtc-fedha-{$data['from']}-{$data['to']}");
    }

    public function statementWord(Request $request, FinancialStatement $statement, ReportDocument $document, Papers $papers)
    {
        $data = json_decode(json_encode($this->chosen($request, $statement)), true);
        $data['signatures'] = $papers->signed('statement', $papers->ofStatement($data));
        $path = tempnam(sys_get_temp_dir(), 'kdtc');
        $document->statement($data, $path);
        AuditEntry::record('Downloaded financial report', $data['from'].' - '.$data['to']);

        return response()->download($path, "KDTC-ripoti-ya-fedha-{$data['from']}-{$data['to']}.docx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->deleteFileAfterSend();
    }

    private function chosen(Request $request, FinancialStatement $statement): array
    {
        if ($request->filled('from')) {
            return $statement->between(...$this->period($request));
        }
        if (! $request->filled('type')) {
            return $statement->all();
        }
        $data = $request->validate(['type' => 'required|in:month,quarter,half,year', 'year' => 'required|integer|min:2020|max:2100', 'number' => 'required|integer|min:1|max:12']);
        abort_if($data['number'] > 12 / FinancialStatement::MONTHS[$data['type']], 422);

        return $statement->build($data['type'], (int) $data['year'], (int) $data['number']);
    }

    private function download(array $rows, string $name)
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row), escape: '');
            }
            fclose($out);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function period(Request $request): array
    {
        $data = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        if ($from->diffInDays($to) > 1900) {
            $this->refuse('from', __('Choose five years or less.'));
        }

        return [$from, $to];
    }
}
