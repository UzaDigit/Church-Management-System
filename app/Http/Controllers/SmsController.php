<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Sms;
use App\Services\SmsNotices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

/** The SMS company, which notices also go by SMS, to whom, and how many in a day. Administrators only (see routes/web.php). */
class SmsController extends Controller
{
    public function __construct(private Sms $sms, private SmsNotices $notices) {}

    public function index()
    {
        $month = SmsMessage::where('created_at', '>', now()->subDays(30))->where('status', 'sent');
        $people = User::active()->orderBy('name')->get(['id', 'name', 'phone', 'role', 'wants_sms', 'sms_rule']);

        return [
            'sms' => $this->sms->shown(),
            'groups' => config('notices.groups'), 'sections' => config('notices.sections'),
            'events' => collect(config('notices.events'))->map(fn ($e, $key) => ['key' => $key, 'start' => SmsNotices::start($key), 'quiet' => in_array($key, config('notices.quiet'), true)] + $e)->values(),
            'setting' => $this->notices->setting(),
            'today' => SmsMessage::usedToday(), 'month' => (int) (clone $month)->sum('parts'), 'by_event' => (clone $month)->selectRaw('event, count(*) as n')->groupBy('event')->pluck('n', 'event'),
            'waiting' => SmsMessage::whereIn('status', ['failed', 'held'])->whereNotNull('text')->where('created_at', '>', now()->subDays(3))->count(),
            'people' => $people->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role, 'rule' => $u->sms_rule, 'wants' => $u->wants_sms, 'has' => filled($u->phone)]),
            'log' => $this->log(SmsMessage::latest('id')->limit(40)),
        ];
    }

    /** What was sent on the chosen dates. */
    public function sent(Request $request) { return $this->log($this->within(SmsMessage::latest('id'), $request, 'created_at', true)->limit(500)); }

    private function log($query) { return $query->with('user:id,name')->get()->map(fn (SmsMessage $m) => $m->only(['id', 'to', 'event', 'status', 'problem', 'parts', 'text']) + ['name' => $m->user?->name, 'at' => $m->created_at->format('Y-m-d H:i')]); }

    public function save(Request $request)
    {
        $data = $request->validate(['on' => 'required|boolean', 'limit' => 'required|integer|min:1|max:20000', 'lang' => 'required|in:sw,en', 'parts' => 'required|integer|in:1,2', 'price' => 'nullable|numeric|min:0|max:1000', 'events' => 'required|array:'.implode(',', array_keys(config('notices.events'))), 'events.*' => 'present|array', 'events.*.*' => Rule::in(array_keys(config('notices.groups')))]);
        $this->keep(['notices' => $data['on']] + collect($data)->except('on')->all());
        AuditEntry::record('Set SMS notifications', ($data['on'] ? '' : __('off').', ').$data['limit']);

        return $this->done(__('Saved'));
    }

    /** The company and the account. The key is stored locked and never shown again. */
    public function connect(Request $request)
    {
        $data = $request->validate(['on' => 'required|boolean', 'way' => ['required', Rule::in(array_keys(Sms::WAYS))], 'user' => 'nullable|required_if:on,true|string|max:120', 'key' => 'nullable|string|max:300', 'from' => ['nullable', 'string', 'max:11', 'regex:/^[A-Za-z0-9 ._-]+$/']]);
        $old = $this->sms->setting();
        $kept = $old['key'] && $old['way'] === $data['way'];   // the key of another company is of no use here
        if ($data['on'] && ! $kept && blank($data['key'] ?? null)) {
            $this->refuse('key', __('Paste the API key.'));
        }
        if ($data['on'] && Sms::WAYS[$data['way']] && blank($data['from'] ?? null)) {
            $this->refuse('from', __('This company sends only with a sender name they have approved.'));
        }
        $this->keep(['user' => trim($data['user'] ?? '') ?: null, 'from' => trim($data['from'] ?? '') ?: null, 'key' => filled($data['key'] ?? null) ? Crypt::encryptString(trim($data['key'])) : ($kept ? $old['key'] : null)] + $data);
        AuditEntry::record('Set up SMS', $data['on'] ? $data['way'] : __('off'));

        return $this->done(__('Saved'));
    }

    private function keep(array $new): void { Setting::updateOrCreate(['key' => 'sms'], ['value' => $new + $this->sms->setting()]); }

    /** One person: always, never, or as their group. */
    public function person(Request $request, User $member)
    {
        $member->update($request->validate(['sms_rule' => 'nullable|in:always,never']));
        AuditEntry::record('Set SMS notifications', $member->name);

        return $this->done(__('Saved'));
    }

    public function retry()
    {
        abort_unless($this->sms->ready(), 409, __('SMS is not connected.'));

        return $this->done(__(':n SMS were sent.', ['n' => $this->notices->retry()]));
    }

    public function test(Request $request)
    {
        $why = $this->sms->send($request->user(), 'KDTC: jaribio la SMS limefanikiwa.', 'test');
        abort_if($why !== null, 502, (string) $why);

        return $this->done(__('Sent to :to', ['to' => $request->user()->phone]));
    }
}
