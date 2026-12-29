<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\FollowUp;
use App\Models\MemberDetail;
use App\Models\Notice;
use App\Models\Setting;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The short journey of salvation (resources/js/safari.js). Only what someone chooses to send comes here, and that they finished; the rest stays on the phone. */
class SafariController extends Controller
{
    private const GUEST = ['name' => 'required|string|min:3|max:120', 'phone' => 'required|string|max:20', 'email' => 'nullable|email|max:190', 'region' => 'nullable|string|max:60', 'agree' => 'accepted'];

    /** Only what an administrator changed; the original words are in the app itself. */
    public function words()
    {
        $own = Setting::read('safari');

        return ['texts' => (object) ($own['texts'] ?? []), 'questions' => $own['questions'] ?? null];
    }

    /** The address people send to each other, with a title and picture for WhatsApp and Facebook. */
    public function page()
    {
        return view('app', ['share' => ['title' => 'Safari Fupi ya Wokovu', 'text' => 'Vituo vinne vifupi, dakika tano. Kila mtu anakaribishwa: mwenye imani, mwenye maswali, au anayeangalia tu.', 'picture' => url('/share/safari.jpg')]]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'texts' => 'present|array|max:100', 'texts.*' => 'array|size:2', 'texts.*.*' => 'required|string|max:1500',
            'questions' => 'nullable|array|max:40', 'questions.*.q' => 'required|array|size:2', 'questions.*.q.*' => 'required|string|max:200', 'questions.*.a' => 'required|array|size:2', 'questions.*.a.*' => 'required|string|max:1500',
            'questions.*.words' => 'present|array|max:40', 'questions.*.words.*' => 'string|max:60',
        ], ['required' => __('Write it in both languages.')]);
        abort_if(collect($data['texts'])->keys()->contains(fn ($k) => ! preg_match('/^(open\.[a-z_]{1,12}|meaning|thanks|stop[1-4]\.[a-z]{1,8}\d?)$/', (string) $k)), 422);
        Setting::updateOrCreate(['key' => 'safari'], ['value' => ['texts' => $data['texts'], 'questions' => $data['questions'] ?? null]]);
        AuditEntry::record('Changed the words of the short journey');

        return ['message' => __('Saved')];
    }

    /** A question for a real person. A visitor leaves a name and phone, so that someone can answer. */
    public function question(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['question' => 'required|string|min:3|max:500', 'stop' => 'nullable|integer|between:1,4'] + ($user ? [] : self::GUEST), ['agree.accepted' => __('Tick to agree, so that KDTC may contact you.')]);
        [$who, $more] = $user ? [['user_id' => $user->id], []] : $this->guest($data);
        $open = $this->keep($who, 'Safari Fupi: '.$data['question'], $more);
        $name = $open->name();
        // The question itself is only on the page of member care, not in the notice or its email.
        $team = User::active()->with('department')->get()->filter(fn (User $u) => $u->managesCare() || $u->id === $open->assigned_to)->pluck('id');
        Notice::send($team, "$name has a question about salvation. Open it to read.", "$name ana swali kuhusu wokovu. Fungua kulisoma.", 'care', 'salvation');

        return $user ? $this->done() : ['message' => __('Sent')];
    }

    /** "Yes, I want to be saved": someone from KDTC will pray with them. A member is known already; a visitor gives a name and phone. */
    public function yes(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['call_time' => ['required', Rule::in(FollowUp::TIMES)], 'call_on' => 'nullable|required_if:call_time,chosen|date_format:Y-m-d|after_or_equal:today|before:+3 months', 'call_at' => 'nullable|required_if:call_time,chosen|date_format:H:i', 'note' => 'nullable|string|max:500'] + ($user ? [] : self::GUEST),
            ['call_on.*' => __('Choose a day from today, within three months.'), 'call_at.*' => __('Choose the time.'), 'agree.accepted' => __('Tick to agree, so that KDTC may contact you.')]);
        $set = $data['call_time'] === 'chosen';
        $set && $data['call_on'].' '.$data['call_at'] <= now()->format('Y-m-d H:i') && throw ValidationException::withMessages(['call_at' => __('This time has passed. Choose a later one.')]);
        if ($user) {
            $who = ['user_id' => $user->id];
            MemberDetail::where('user_id', $user->id)->value('saved') === 'yes' || MemberDetail::updateOrCreate(['user_id' => $user->id], ['saved' => 'no', 'saved_when' => null, 'saved_ready' => 'yes']);
        } else {
            [$who, $more] = $this->guest($data);
        }
        $row = $this->keep($who, $data['note'] ?? null, ['call_time' => $data['call_time'], 'call_on' => $set ? $data['call_on'] : null, 'call_at' => $set ? $data['call_at'] : null] + ($user ? [] : $more));
        $name = $row->name();
        $team = User::active()->with('department')->get()->filter(fn (User $u) => $u->managesCare() || $u->id === $row->assigned_to)->pluck('id');
        Notice::send($team, "$name wants to be saved and asks for prayer. Please choose who will contact them.", "$name anataka kuokoka na anaomba kuombewa. Tafadhali chagua wa kuwasiliana naye.", 'care', 'salvation');

        return $user ? $this->done(__('Sent')) : ['message' => __('Sent')];
    }

    /** Someone came to the last stop. A visitor is only counted; a member once, and once more if they were saved since. */
    public function finished(Request $request)
    {
        $was = $request->validate(['was_saved' => 'required|boolean'])['was_saved'];
        $user = $request->user();
        if ($user) {
            $was = $was || MemberDetail::where('user_id', $user->id)->value('saved') === 'yes';
            DB::table('journey_ends')->insertOrIgnore(['user_id' => $user->id, 'was_saved' => $was, 'ended_on' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        } else {
            DB::table('journey_ends')->insert(['user_id' => null, 'was_saved' => (bool) $was, 'ended_on' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        }

        return ['message' => ''];
    }

    /** Who a visitor is, and what is kept about them. */
    private function guest(array $data): array
    {
        $phone = Phone::normalize($data['phone']);
        Phone::valid($phone) || throw ValidationException::withMessages(['phone' => __('Check the phone number.')]);

        return [['user_id' => null, 'guest_phone' => $phone], ['guest_name' => $data['name']] + (filled($data['region'] ?? null) ? ['guest_region' => $data['region']] : []) + (filled($data['email'] ?? null) ? ['guest_email' => $data['email']] : [])];
    }

    /** One open salvation follow-up for each person; what they write later is added to it. */
    private function keep(array $who, ?string $text, array $more = []): FollowUp
    {
        $open = FollowUp::where($who)->where('reason', 'salvation')->whereNull('done_on')->latest('id')->first();
        if (! $open) {
            return FollowUp::create($who + $more + ['reason' => 'salvation', 'note' => $text, 'created_by' => $who['user_id']]);
        }
        $open->update($more + ['note' => $text ? mb_substr(trim($open->note."\n".$text), -1000) : $open->note]);

        return $open;
    }
}
