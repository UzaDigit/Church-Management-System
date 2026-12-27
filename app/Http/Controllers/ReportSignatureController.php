<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Notice;
use App\Models\PeriodReport;
use App\Models\ReportSignature;
use App\Models\User;
use App\Services\OrganisationReport;
use App\Support\ReportParts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Signing the KDTC report on a phone or a computer. Each person signs alone, from their own account, and only when the figures and words can no longer change. */
class ReportSignatureController extends OrganisationReportController
{
    /** The administrator chooses who must sign. Those already signed stay as they are. */
    public function choose(Request $request)
    {
        $key = $this->key($request);
        $data = $request->validate(['people' => 'required|array|min:1|max:6', 'people.*.user_id' => 'required|integer|distinct', 'people.*.role' => 'required|string|max:80']);
        $users = User::active()->whereIn('id', array_column($data['people'], 'user_id'))->get()->keyBy('id');
        $users->count() === count($data['people']) || $this->refuse('people', __('Some of these people are not active members.'));
        $row = PeriodReport::firstOrCreate($key);
        $new = DB::transaction(function () use ($data, $users, $row) {
            $row->signatures()->whereNull('signed_at')->whereNotIn('user_id', $users->keys())->delete();
            abort_if($row->signatures()->whereNotNull('signed_at')->where(fn ($q) => $q->whereNull('user_id')->orWhereNotIn('user_id', $users->keys()))->exists(), 409, __('Someone who has already signed cannot be taken off. Reopen the report first.'));
            $new = [];
            foreach ($data['people'] as $i => $p) {
                [$sw, $en] = ['Prepared by' => ['Imeandaliwa na', 'Prepared by'], 'Imeandaliwa na' => ['Imeandaliwa na', 'Prepared by'], 'Approved by' => ['Imeidhinishwa na', 'Approved by'], 'Imeidhinishwa na' => ['Imeidhinishwa na', 'Approved by']][$p['role']] ?? [$p['role'], $p['role']];
                $s = $row->signatures()->firstOrNew(['user_id' => $p['user_id']]);
                $s->exists || $new[] = $p['user_id'];
                $s->fill(['place' => $i + 1] + ($s->signed_at ? [] : ['name' => $users[$p['user_id']]->name, 'role_sw' => $sw, 'role_en' => $en]))->save();
            }

            return $new;
        });
        AuditEntry::record('Chose who signs KDTC report', $this->label($key).': '.$users->pluck('name')->join(', '));
        if ($row->completed_on) {
            $this->ask($row, $new);
        }

        return $this->done(__('Saved'));
    }

    /** "Send notification" beside someone who has not signed, or to all of them. */
    public function remind(Request $request)
    {
        $row = PeriodReport::where($this->key($request))->whereNotNull('completed_on')->first() ?? abort(409, __('Complete the report first. Then it can be signed.'));
        $only = $request->validate(['signature_id' => 'nullable|integer'])['signature_id'] ?? null;
        $wait = $row->signatures()->whereNull('signed_at')->when($only, fn ($q) => $q->whereKey($only))->pluck('user_id')->filter()->all();
        abort_unless($wait, 409, __('Already handled.'));
        $this->ask($row, $wait);

        return $this->done(__('Notification sent'));
    }

    private function ask(PeriodReport $row, array $ids): void
    {
        $label = $this->label($row->only(['type', 'year', 'number']));
        Notice::send($ids, "The KDTC report $label is waiting for your signature.", "Ripoti ya KDTC $label inasubiri saini yako.", 'sign-reports', 'sign', true);
        $row->signatures()->whereIn('user_id', $ids)->update(['asked_at' => now()]);
    }

    // ---------- The one who signs ----------

    public function mine(Request $request)
    {
        return ['reports' => ReportSignature::with('report')->where('user_id', $request->user()->id)->whereHas('report', fn ($q) => $q->whereNotNull('completed_on'))->orderByRaw('signed_at is not null')->latest('id')->limit(40)->get()
            ->map(fn (ReportSignature $s) => $s->report->only(['id', 'type', 'year', 'number', 'completed_on']) + ['role_sw' => $s->role_sw, 'role_en' => $s->role_en, 'signed' => $s->signed_at?->toDateString()])];
    }

    /** Whoever must sign may read the whole report first. */
    public function open(Request $request, PeriodReport $report, OrganisationReport $figures)
    {
        $this->own($request, $report);

        return ReportParts::only($this->read($report->only(['type', 'year', 'number']), $figures), ReportParts::all());
    }

    public function sign(Request $request, PeriodReport $report)
    {
        $data = $request->validate(['image' => 'required|string|max:400000', 'agree' => 'accepted']);
        $bytes = str_starts_with($data['image'], 'data:image/png;base64,') ? base64_decode(substr($data['image'], 22), true) : false;
        $size = $bytes ? @getimagesizefromstring($bytes) : false;
        $size && $size[2] === IMAGETYPE_PNG && $size[0] >= 40 && $size[0] <= 2400 && $size[1] <= 1600 || $this->refuse('image', __('Sign in the box again.'));
        $left = DB::transaction(function () use ($request, $report, $bytes) {
            $row = PeriodReport::lockForUpdate()->findOrFail($report->id);
            abort_unless($row->completed_on, 409, __('Complete the report first. Then it can be signed.'));
            $mine = $this->own($request, $row);
            abort_if($mine->signed_at, 409, __('You have already signed this report.'));
            $mine->update(['image' => base64_encode($bytes), 'signed_at' => now(), 'name' => $request->user()->name]);

            return $row->signatures()->whereNull('signed_at')->count();
        });
        $label = $this->label($report->only(['type', 'year', 'number']));
        AuditEntry::record('Signed KDTC report', $label);
        $left ? Notice::send(User::office(null), $request->user()->name." signed the KDTC report $label. Still waiting: $left.", $request->user()->name." amesaini Ripoti ya KDTC $label. Bado wanasubiriwa: $left.", 'kdtc-report', 'report')
            : Notice::send(User::office(null), "Everyone has signed the KDTC report $label. It can now be shared.", "Wote wamesaini Ripoti ya KDTC $label. Sasa inaweza kushirikishwa.", 'kdtc-report', 'report', true);

        return $this->done(__('Your signature is on the report'));
    }

    private function own(Request $request, PeriodReport $report): ReportSignature
    {
        return $report->signatures()->where('user_id', $request->user()->id)->first() ?? abort(404, __('You are not asked to sign this report.'));
    }
}
