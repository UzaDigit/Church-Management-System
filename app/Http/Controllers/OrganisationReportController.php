<?php

namespace App\Http\Controllers;

use App\Documents\ReportDocument;
use App\Models\AuditEntry;
use App\Models\PeriodReport;
use App\Services\FinancialStatement;
use App\Services\OrganisationReport;
use App\Support\ReportParts;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\Request;

/** Administrators and the treasurer read it; administrators write, complete and reopen it. */
class OrganisationReportController extends Controller
{
    public function show(Request $request, OrganisationReport $report)
    {
        return ['all_parts' => ReportParts::listed()] + ReportParts::only($this->read($this->key($request), $report), ReportParts::all());
    }

    /** The whole report, or the parts asked for. */
    public function word(Request $request, OrganisationReport $report)
    {
        $key = $this->key($request);
        $parts = ReportParts::clean(explode(',', (string) $request->query('parts', '')));

        return $this->file($key, ReportParts::only($this->read($key, $report), $parts ?: ReportParts::all()));
    }

    protected function file(array $key, array $report)
    {
        $path = tempnam(sys_get_temp_dir(), 'kdtc');
        app(ReportDocument::class)->organisation($report, $path);
        AuditEntry::record('Downloaded KDTC report', $this->label($key));

        return response()->download($path, 'KDTC-'.($key['type'] === 'year' ? 'ripoti-ya-mwaka-' : 'ripoti-').str_replace(' ', '-', $this->label($key)).'.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->deleteFileAfterSend();
    }

    /** Through JSON, so new figures and stored ones have the same shape. */
    protected function read(array $key, OrganisationReport $report): array
    {
        $saved = PeriodReport::where($key)->first();

        return json_decode(json_encode($key + [
            // A completed report keeps its own figures, so later corrections do not change what was presented.
            'figures' => $saved?->completed_on ? $saved->figures : $report->build(...array_values($key)),
            'texts' => $saved?->texts ?: [], 'completed_on' => $saved?->completed_on, 'completed_by' => $saved?->completed_by,
            'signatures' => $saved?->signatures->map(fn ($s) => $s->only(['id', 'user_id', 'name', 'role_sw', 'role_en']) + ['signed' => $s->signed_at?->toDateString(), 'asked' => $s->asked_at?->toDateString(), 'image' => $s->image ? 'data:image/png;base64,'.$s->image : null]) ?? [],
        ]), true);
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
        Notice::send($row->signatures()->pluck('user_id'), 'The KDTC report '.$this->label($key).' is waiting for your signature.', 'Ripoti ya KDTC '.$this->label($key).' inasubiri saini yako.', 'sign-reports', 'sign', true);

        return $this->done(__('Report completed'));
    }

    public function reopen(Request $request)
    {
        $key = $this->key($request);
        $row = PeriodReport::where($key)->whereNotNull('completed_on')->firstOrFail();
        $row->update(['figures' => null, 'completed_on' => null, 'completed_by' => null]);
        // What was signed is about to change, so everyone signs again.
        $row->signatures()->update(['image' => null, 'signed_at' => null, 'asked_at' => null]);
        AuditEntry::record('Reopened KDTC report', $this->label($key));

        return $this->done(__('Report reopened'));
    }

    protected function key(Request $request): array
    {
        $data = $request->validate(['type' => 'required|in:quarter,half,year', 'year' => 'required|integer|min:2020|max:2100', 'number' => 'required|integer|min:1|max:4']);
        abort_if($data['number'] > 12 / FinancialStatement::MONTHS[$data['type']], 422);

        return ['type' => $data['type'], 'year' => (int) $data['year'], 'number' => (int) $data['number']];
    }

    protected function label(array $key): string
    {
        return $key['type'] === 'year' ? (string) $key['year'] : ($key['type'] === 'half' ? 'H' : 'Q').$key['number'].' '.$key['year'];
    }
}
