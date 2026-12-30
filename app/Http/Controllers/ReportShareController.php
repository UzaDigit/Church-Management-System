<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Notice;
use App\Models\PeriodReport;
use App\Models\ReportShare;
use App\Models\User;
use App\Services\Emails;
use App\Services\Mailer;
use App\Services\OrganisationReport;
use App\Support\ReportParts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The administrator lets members read a KDTC report, whole or in parts; the member reads it after logging in. A link sent on to someone else opens nothing. */
class ReportShareController extends OrganisationReportController
{
    // ---------- Administrator ----------

    public function index(Request $request, Mailer $mailer)
    {
        $row = PeriodReport::where($this->key($request))->first();

        return [
            'parts' => ReportParts::listed(), 'signed' => (bool) $row?->isSigned(), 'mail_ready' => $mailer->ready(), 'link' => $row ? url("/app/shared-reports/{$row->id}") : null,
            'people' => User::active()->whereKeyNot($request->user()->id)->orderBy('name')->get(['id', 'name', 'phone', 'email', 'wants_email', 'email_rule', 'role', 'leadership_id', 'office_key', 'department_id'])
                ->map(fn (User $u) => $u->only(['id', 'name', 'phone', 'role', 'department_id']) + ['title_sw' => $u->title()[0], 'title_en' => $u->title()[1]] + ['email' => $this->mailable($u)]),
            'shares' => $row ? ReportShare::with('user:id,name,phone,email,wants_email,email_rule,status')->where('period_report_id', $row->id)->get()->sortBy('user.name')->values()
                ->map(fn (ReportShare $s) => $s->only(['id', 'user_id', 'parts']) + ['name' => $s->user->name, 'phone' => $s->user->phone, 'email' => $this->mailable($s->user), 'active' => $s->user->status === 'active',
                    'opened' => $s->opened_at?->toDateString(), 'emailed' => $s->emailed_at?->toDateString(), 'whatsapp' => $s->whatsapp_at?->toDateString()]) : [],
        ];
    }

    public function store(Request $request, Emails $emails)
    {
        $key = $this->key($request);
        $data = $request->validate([
            'members' => 'required|array|min:1|max:2000', 'members.*' => 'integer|distinct', 'parts' => 'required|array|min:1', 'parts.*' => ['string', 'distinct', Rule::in(ReportParts::all())], 'email' => 'boolean',
        ]);
        $people = User::active()->whereIn('id', $data['members'])->get();
        $people->count() === count($data['members']) || $this->refuse('members', __('Some of these people are not active members.'));
        $parts = ReportParts::clean($data['parts']);
        $row = $this->signed(PeriodReport::where($key)->first());
        [$en, $sw] = $this->news($key);
        DB::transaction(function () use ($people, $parts, $row, $request, $en, $sw) {
            foreach ($people as $u) {
                $share = ReportShare::updateOrCreate(['period_report_id' => $row->id, 'user_id' => $u->id], ['parts' => $parts, 'shared_by' => $request->user()->id]);
                // Changing the parts later is not news.
                if ($share->wasRecentlyCreated) {
                    Notice::create(['user_id' => $u->id, 'text_en' => $en, 'text_sw' => $sw, 'page' => 'shared-reports']);
                }
            }
        });
        AuditEntry::record('Shared KDTC report', $this->label($key).': '.$people->count().' ('.implode(', ', $parts).')');
        $sent = ($data['email'] ?? false) ? $this->mail($emails, $row, $people, $key) : null;

        return $this->done($sent === null ? __('The report was shared.') : __('The report was shared. Emails sent: :n.', ['n' => $sent]));
    }

    public function email(ReportShare $share, Emails $emails)
    {
        $this->signed($share->report);
        abort_unless($share->user->isActive() && $this->mailable($share->user), 409, __('This person has no email, or does not want emails.'));
        abort_unless($this->mail($emails, $share->report, collect([$share->user]), $share->report->only(['type', 'year', 'number'])), 409, __('The email was not sent. Check Email notifications.'));

        return $this->done(__('Email sent'));
    }

    public function whatsapp(ReportShare $share)
    {
        $share->update(['whatsapp_at' => now()]);

        return $this->done();
    }

    public function destroy(ReportShare $share)
    {
        AuditEntry::record('Stopped sharing KDTC report', $this->label($share->report->only(['type', 'year', 'number'])).': '.$share->user->name);
        $share->delete();

        return $this->done(__('Removed'));
    }

    // ---------- The member ----------

    public function mine(Request $request)
    {
        return ['reports' => ReportShare::with('report')->where('user_id', $request->user()->id)->latest()->get()
            ->map(fn (ReportShare $s) => $s->report->only(['id', 'type', 'year', 'number', 'completed_on']) + ['shared_on' => $s->created_at->toDateString(), 'opened' => $s->opened_at !== null])];
    }

    public function open(Request $request, PeriodReport $report, OrganisationReport $figures)
    {
        $share = $this->share($request, $report);
        $share->update(['opened_at' => now()]);

        return ReportParts::only($this->read($report->only(['type', 'year', 'number']), $figures), $share->parts);
    }

    public function openWord(Request $request, PeriodReport $report, OrganisationReport $figures)
    {
        $key = $report->only(['type', 'year', 'number']);

        return $this->file($key, ReportParts::only($this->read($key, $figures), $this->share($request, $report)->parts));
    }

    /** Nothing goes out before the last signature. */
    private function signed(?PeriodReport $row): PeriodReport
    {
        return $row?->isSigned() ? $row : abort(409, __('The report can be shared when everyone required has signed it.'));
    }

    private function share(Request $request, PeriodReport $report): ReportShare
    {
        $share = ReportShare::where('period_report_id', $report->id)->where('user_id', $request->user()->id)->first() ?? abort(404, __('This report is not shared with you.'));
        $report->isSigned() || abort(409, __('This report is being corrected. It opens again when everyone has signed it.'));

        return $share;
    }

    // ---------- Words and emails ----------

    /** An address, and no wish to be left alone. */
    private function mailable(User $u): bool { return filled($u->email) && $u->wants_email && $u->email_rule !== 'never'; }

    private function mail(Emails $emails, PeriodReport $row, $people, array $key): int
    {
        [$en, $sw] = $this->news($key);
        $sent = $emails->now($people->filter(fn ($u) => $this->mailable($u)), 'report_shared', ['sw' => $sw, 'en' => $en, 'page' => "shared-reports/{$row->id}"]);
        ReportShare::where('period_report_id', $row->id)->whereIn('user_id', $sent)->update(['emailed_at' => now()]);

        return count($sent);
    }

    private function news(array $key): array
    {
        $en = $key['type'] === 'year' ? "KDTC Annual Report {$key['year']}" : 'KDTC report, '.($key['type'] === 'half' ? ['first', 'second'][$key['number'] - 1].' half of ' : "quarter {$key['number']}, ").$key['year'];
        $sw = $key['type'] === 'year' ? "Ripoti ya Mwaka {$key['year']} ya KDTC" : 'Ripoti ya KDTC, '.($key['type'] === 'half' ? 'nusu ya '.['kwanza', 'pili'][$key['number'] - 1].' ya ' : "robo ya {$key['number']}, ").$key['year'];

        return ["$en has been shared with you.", "Umeshirikishwa: $sw."];
    }
}
