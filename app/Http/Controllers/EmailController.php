<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Email;
use App\Models\Setting;
use App\Models\User;
use App\Services\Emails;
use App\Services\Mailer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Which notices also go by email, to whom, and how many in a day. Administrators only (see routes/web.php). */
class EmailController extends Controller
{
    public function __construct(private Emails $emails, private Mailer $mailer) {}

    public function index()
    {
        $month = Email::where('created_at', '>', now()->subDays(30))->where('status', 'sent');
        $people = User::active()->orderBy('name')->get(['id', 'name', 'email', 'role', 'wants_email', 'email_rule']);

        return [
            'mail' => $this->mailer->shown(),
            'groups' => config('notices.groups'), 'sections' => config('notices.sections'),
            'events' => collect(config('notices.events'))->map(fn ($e, $key) => ['key' => $key, 'start' => $e['email']] + $e)->values(),
            'setting' => $this->emails->setting(),
            'today' => Email::usedToday(), 'month' => (clone $month)->count(), 'by_event' => (clone $month)->selectRaw('event, count(*) as n')->groupBy('event')->pluck('n', 'event'),
            'waiting' => Email::whereIn('status', ['failed', 'held'])->whereNotIn('event', ['certificate', 'code'])->where('created_at', '>', now()->subDays(3))->count(),
            'people' => $people->map(fn (User $u) => $u->only(['id', 'name', 'role', 'email_rule', 'wants_email']) + ['has_email' => filled($u->email)]),
            'log' => $this->log(Email::latest('id')->limit(40)),
        ];
    }

    /** What was sent on the chosen dates. */
    public function sent(Request $request) { return $this->log($this->within(Email::latest('id'), $request, 'created_at', true)->limit(500)); }

    private function log($query) { return $query->get()->map(fn (Email $e) => $e->only(['id', 'to', 'name', 'event', 'status', 'problem']) + ['text_sw' => $e->items[0]['sw'] ?? null, 'text_en' => $e->items[0]['en'] ?? null, 'at' => $e->created_at->format('Y-m-d H:i')]); }

    public function save(Request $request)
    {
        $events = config('notices.events');
        $data = $request->validate(['on' => 'required|boolean', 'limit' => 'required|integer|min:1|max:20000', 'events' => 'required|array:'.implode(',', array_keys($events)), 'events.*' => 'present|array', 'events.*.*' => Rule::in(array_keys(config('notices.groups')))]);
        Setting::updateOrCreate(['key' => 'emails'], ['value' => $data]);
        AuditEntry::record('Set email notifications', ($data['on'] ? '' : __('off').', ').$data['limit']);

        return $this->done(__('Saved'));
    }

    /** One person: always, never, or as their group. */
    public function person(Request $request, User $member)
    {
        $member->update($request->validate(['email_rule' => 'nullable|in:always,never']));
        AuditEntry::record('Set email notifications', $member->name);

        return $this->done(__('Saved'));
    }

    public function retry()
    {
        abort_unless($this->mailer->ready(), 409, __('Set up the email service first.'));
        $sent = $this->emails->retry();

        return $this->done(__(':n emails were sent.', ['n' => $sent]));
    }

    /** A small email to the administrator, to see that it arrives. */
    public function test(Request $request)
    {
        abort_unless($this->mailer->ready(), 409, __('Set up the email service first.'));
        $me = $request->user();
        abort_unless($me->email, 409, __('Add your own email in My profile first.'));
        $row = Email::create(['user_id' => $me->id, 'to' => $me->email, 'name' => $me->name, 'event' => 'test', 'attempts' => 3, 'batch' => (string) Str::uuid(),
            'items' => [['sw' => 'Jaribio: barua pepe za KDTC zinafanya kazi.', 'en' => 'Test: KDTC emails are working.', 'page' => 'emails']]]);
        $answer = $this->mailer->notify(collect([$row]), $row->batch);
        $row->update(['status' => $answer['ok'] ? 'sent' : 'failed', 'problem' => $answer['why']]);
        abort_unless($answer['ok'], 502, (string) $answer['why']);

        return $this->done(__('Sent to :to', ['to' => $me->email]));
    }
}
