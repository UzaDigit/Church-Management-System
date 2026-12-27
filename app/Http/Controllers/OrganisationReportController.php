<?php

namespace App\Http\Controllers;

use App\Documents\ReportDocument;
use App\Models\AuditEntry;
use App\Models\PeriodReport;
use App\Services\FinancialStatement;
use App\Services\OrganisationReport;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\Request;

/** Administrators and the treasurer read it; administrators write, complete and reopen it. */
class OrganisationReportController extends Controller
{
    public function show(Request $request, OrganisationReport $report)
    {
        return $this->read($this->key($request), $report);
    }

    public function word(Request $request, OrganisationReport $report, ReportDocument $document)
    {
        $key = $this->key($request);
        $path = tempnam(sys_get_temp_dir(), 'kdtc');
        // Through JSON, so new figures and stored ones have the same shape.
        $document->organisation(json_decode(json_encode($this->read($key, $report)), true), $path);
        AuditEntry::record('Downloaded KDTC report', $this->label($key));

        return response()->download($path, 'KDTC-'.($key['type'] === 'year' ? 'ripoti-ya-mwaka-' : 'ripoti-').str_replace(' ', '-', $this->label($key)).'.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->deleteFileAfterSend();
    }

    private function read(array $key, OrganisationReport $report): array
    {
        $saved = PeriodReport::where($key)->first();

        return $key + [
            // A completed report keeps its own figures, so later corrections do not change what was presented.
            'figures' => $saved?->completed_on ? $saved->figures : $report->build(...array_values($key)),
            'texts' => $saved?->texts ?: (object) [], 'completed_on' => $saved?->completed_on, 'completed_by' => $saved?->completed_by,
        ];
    }

    public function save(Request $request)
    {
        $key = $this->key($request);
        abort_if(PeriodReport::where($key)->whereNotNull('completed_on')->exists(), 409, __('This report is completed. Reopen it to make changes.'));
        $texts = $request->validate([
            'texts' => 'present|array:message,achievements,challenges,lessons,plans,thanks,projects,activities,departments',
            'texts.message' => 'nullable|string|max:6000', 'texts.achievements' => 'nullable|string|max:6000', 'texts.challenges' => 'nullable|string|max:6000',
            'texts.lessons' => 'nullable|string|max:6000', 'texts.plans' => 'nullable|string|max:6000', 'texts.thanks' => 'nullable|string|max:3000',
            'texts.projects' => 'array|max:200', 'texts.projects.*' => 'nullable|string|max:2000', 'texts.departments' => 'array|max:200', 'texts.departments.*' => 'nullable|string|max:2000',
            'texts.activities' => 'array|max:300', 'texts.activities.*' => 'array:note,people', 'texts.activities.*.note' => 'nullable|string|max:2000', 'texts.activities.*.people' => 'nullable|integer|min:0|max:1000000',
        ])['texts'];
        PeriodReport::updateOrCreate($key, ['texts' => $texts]);

        return $this->done(__('Saved'));
    }

    public function complete(Request $request, OrganisationReport $report)
    {
        $key = $this->key($request);
        $figures = $report->build(...array_values($key));
        abort_unless($figures['finished'], 409, __('This period is not over yet.'));
        $row = PeriodReport::firstOrNew($key);
        abort_if($row->completed_on, 409, __('Already handled.'));
        $row->fill(['figures' => $figures, 'completed_on' => now()->toDateString(), 'completed_by' => $request->user()->name])->save();
        AuditEntry::record('Completed KDTC report', $this->label($key));
        Notice::send([...User::office('finance_see'), ...User::allowed('report')->pluck('id')], 'KDTC report completed: '.$this->label($key), 'Ripoti ya KDTC imekamilishwa: '.$this->label($key), 'kdtc-report', 'report');

        return $this->done(__('Report completed'));
    }

    public function reopen(Request $request)
    {
        $key = $this->key($request);
        PeriodReport::where($key)->whereNotNull('completed_on')->firstOrFail()->update(['figures' => null, 'completed_on' => null, 'completed_by' => null]);
        AuditEntry::record('Reopened KDTC report', $this->label($key));

        return $this->done(__('Report reopened'));
    }

    private function key(Request $request): array
    {
        $data = $request->validate(['type' => 'required|in:quarter,half,year', 'year' => 'required|integer|min:2020|max:2100', 'number' => 'required|integer|min:1|max:4']);
        abort_if($data['number'] > 12 / FinancialStatement::MONTHS[$data['type']], 422);

        return ['type' => $data['type'], 'year' => (int) $data['year'], 'number' => (int) $data['number']];
    }

    private function label(array $key): string
    {
        return $key['type'] === 'year' ? (string) $key['year'] : ($key['type'] === 'half' ? 'H' : 'Q').$key['number'].' '.$key['year'];
    }
}
