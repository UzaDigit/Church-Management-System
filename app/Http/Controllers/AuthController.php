<?php

namespace App\Http\Controllers;

use App\Models\Contribution;
use App\Models\Expense;
use App\Models\FollowUp;
use App\Models\LoginRecord;
use App\Models\MemberDetail;
use App\Models\Notice;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['phone' => 'required|string|max:30', 'password' => 'required|string|max:200']);

        if (! Auth::attempt(['phone' => Phone::normalize($data['phone']), 'password' => $data['password']], true)) {
            $this->refuse('password', __('The phone number or password is not right.'));
        }
        if (in_array($off = Auth::user()->status, ['suspended', 'inactive'], true)) {
            Auth::logout();
            $this->refuse('phone', $off === 'suspended' ? __('This account is suspended.') : __('This account is closed. Contact KDTC if you want to come back.'));
        }
        $request->session()->regenerate();
        LoginRecord::login($request, Auth::user());

        return $this->done();
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'phone' => 'required|string|max:30', 'email' => 'nullable|email|max:190',
            'region' => 'required|string|max:60', 'church' => 'required|string|max:190',
            'department_id' => 'nullable|exists:departments,id', 'centre_id' => 'nullable|exists:centres,id', 'wants_class_id' => ['nullable', Rule::exists('study_classes', 'id')->where('is_open', true)->where('enrolling', true)], 'wants_activity_id' => ['nullable', Rule::exists('activities', 'id')->where('cancelled', false)], 'password' => ['required', 'string', 'max:200', Password::defaults()], 'agree' => 'accepted',
        ] + MemberDetail::rules(true) + MemberDetail::placeRules() + self::salvationRules());
        $about = array_intersect_key($data, config('about'));
        $data = array_diff_key($data, $about, ['agree' => 1]);
        $data['phone'] = self::uniquePhone($data['phone']);

        $user = DB::transaction(function () use ($data, $about) {
            $user = User::create($data + ['terms_accepted_at' => now(), 'role' => 'member', 'position' => 'member', 'status' => 'pending', 'joined_on' => now()->toDateString()]);
            MemberDetail::keep($user->id, array_diff_key($about, self::salvationRules()));
            // What they sent as a visitor, from the short journey, now belongs to the member.
            FollowUp::whereNull('user_id')->where('guest_phone', $user->phone)->update(['user_id' => $user->id]);
            $this->keepSalvation($user, $about);

            return $user;
        });
        Auth::login($user, true);
        $request->session()->regenerate();
        LoginRecord::login($request, $user);
        if ($user->centre_id && ($leader = $user->centre?->leader_id)) {
            Notice::send((int) $leader, "New person at your centre, waiting for approval: {$user->name}, {$user->phone}", "Mtu mpya kwenye kituo chako, anasubiri kuidhinishwa: {$user->name}, {$user->phone}", 'my-centre', 'member_new');
        }
        Notice::send(User::office('members'), "New member waiting for approval: {$user->name}, {$user->region}, {$user->phone}", "Mwanachama mpya anasubiri kuidhinishwa: {$user->name}, {$user->region}, {$user->phone}", 'members', 'member_new');

        return $this->done();
    }

    /** Someone who was declined has put right what was missing, and asks again. */
    public function again(Request $request)
    {
        $user = $request->user();
        abort_unless($user->status === 'declined', 409, __('Already handled.'));
        $data = $request->validate(['name' => 'sometimes|required|string|max:120', 'church' => 'sometimes|required|string|max:190', 'email' => 'nullable|email|max:190']);
        $user->update($data + ['status' => 'pending', 'declined_reason' => null]);
        Notice::send(User::office('members'), "Asks again to join: {$user->name}, {$user->phone}", "Anaomba tena kujiunga: {$user->name}, {$user->phone}", 'members', 'member_new');

        return $this->done(__('Sent for approval'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->done();
    }

    public function profile(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'phone' => 'required|string|max:30', 'email' => 'nullable|email|max:190', 'region' => 'nullable|string|max:60', 'church' => 'nullable|string|max:190', 'wants_email' => 'boolean', 'wants_sms' => 'boolean', 'district' => 'nullable|string|max:120', 'ward' => 'nullable|string|max:120', 'street' => 'nullable|string|max:120']);
        $place = array_intersect_key($data, MemberDetail::placeRules());
        $data = array_diff_key($data, $place);
        $data['phone'] = self::uniquePhone($data['phone'], $request->user()->id);
        $request->user()->update($data);
        if ($place) {
            MemberDetail::updateOrCreate(['user_id' => $request->user()->id], $place);
        }

        return $this->done(__('Saved'));
    }

    /** The member's own answers about themselves. */
    public function about(Request $request)
    {
        MemberDetail::keep($request->user()->id, $request->validate(MemberDetail::rules(true)));

        return $this->done(__('Saved. Thank you, this helps KDTC to serve you.'));
    }

    /** The answer given when registering, changed later: someone who was not saved yet may be now. */
    public function salvation(Request $request)
    {
        $this->keepSalvation($request->user(), $request->validate(self::salvationRules()), $request->boolean('prayed'));

        return $this->done(__('Saved'));
    }

    private static function salvationRules(): array
    {
        return ['saved' => 'required|in:yes,no', 'saved_when' => ['nullable', 'required_if:saved,yes', 'regex:/^(19|20)\d{2}(-(0[1-9]|1[0-2]))?$/', function ($attribute, $value, $fail) {
            substr($value, 0, 7) > substr(now()->toDateString(), 0, strlen($value)) && $fail(__('This day has not come yet.'));
        }], 'saved_ready' => 'nullable|required_if:saved,no|in:yes,talk,not_yet'];
    }

    /** Someone ready, or who wants to talk, is given to those who care for members. */
    private function keepSalvation(User $user, array $data, bool $prayed = false): void
    {
        $before = $user->details()->first()?->only(['saved', 'saved_ready']);
        $now = ['saved' => $data['saved'], 'saved_when' => $data['saved'] === 'yes' ? $data['saved_when'] : null, 'saved_ready' => $data['saved'] === 'no' ? $data['saved_ready'] : null];
        MemberDetail::updateOrCreate(['user_id' => $user->id], $now);

        $wants = in_array($now['saved_ready'], ['yes', 'talk'], true) && ($before['saved_ready'] ?? null) !== $now['saved_ready'];
        $new = $now['saved'] === 'yes' && (($before['saved'] ?? null) === 'no' || ($prayed && ($before['saved'] ?? null) !== 'yes'));   // prayed just now, in the short journey
        if (! $wants && ! $new) {
            return;
        }
        if (! FollowUp::where('user_id', $user->id)->where('reason', 'salvation')->whereNull('done_on')->exists()) {
            FollowUp::create(['user_id' => $user->id, 'reason' => 'salvation', 'created_by' => $user->id]);
        }
        [$en, $sw] = $new ? ['has received Jesus. Please welcome and follow up.', 'amempokea Yesu. Tafadhali mkaribishe na umfuatilie.'] : ($now['saved_ready'] === 'yes' ? ['is ready to be saved. Please choose who will contact them.', 'yuko tayari kuokoka. Tafadhali chagua wa kuwasiliana naye.'] : ['wants to talk to someone about salvation. Please choose who will contact them.', 'anataka kuzungumza na mtu kuhusu wokovu. Tafadhali chagua wa kuwasiliana naye.']);
        $team = User::active()->with('department')->get()->filter(fn (User $u) => $u->managesCare())->pluck('id');
        Notice::send($team, "{$user->name} $en", "{$user->name} $sw", 'care', 'salvation');
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'string', 'max:200', 'different:current_password', Password::defaults()]]);
        $user = $request->user();
        $user->update(['password' => $data['password'], 'must_change_password' => false]);
        self::endSessions($user, $request->session()->getId());
        Auth::login($user, true);
        $request->session()->regenerate();

        Notice::send($user->id, 'Your password was changed. If it was not you, tell KDTC at once.', 'Nenosiri lako limebadilishwa. Kama si wewe, wajulishe KDTC mara moja.', 'profile', 'password', self: true);

        return $this->done(__('Password changed'));
    }

    /** Removes the person. Money records stay for the accounts, without phone, email or a link to the person. */
    public function destroy(Request $request)
    {
        $request->validate(['current_password' => 'required|current_password']);
        $user = $request->user();
        if ($user->role === 'admin') {
            $this->refuse('current_password', __('An administrator account cannot delete itself.'));
        }

        Auth::logout();
        DB::transaction(function () use ($user) {
            Contribution::where('user_id', $user->id)->update(['payer_name' => __('Former member')]);
            Expense::where('user_id', $user->id)->where('status', 'requested')->update(['status' => 'rejected', 'reason' => __('Former member')]);
            $user->delete();
        });
        Notice::send(User::office('members'), 'A member deleted their account: '.$user->name, 'Mwanachama amefuta akaunti yake: '.$user->name, 'members', 'member_left');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->done(__('Your account was deleted'));
    }

    /** One-tap accounts, only when DEMO_MODE is on. */
    public function demo(Request $request)
    {
        abort_unless(config('kdtc.demo'), 404);
        $data = $request->validate(['role' => 'required|in:member,leader,treasurer,admin']);
        Auth::login(User::active()->where('role', $data['role'])->orderBy('id')->firstOrFail());
        $request->session()->regenerate();

        return $this->done();
    }

    public static function uniquePhone(string $raw, ?int $exceptId = null): string
    {
        $phone = Phone::normalize($raw);
        if (! Phone::valid($phone)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['phone' => __('Check the phone number.')]);
        }
        if (User::where('phone', $phone)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['phone' => __('This number already has an account.')]);
        }

        return $phone;
    }

    public static function endSessions(User $user, ?string $exceptSession = null): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        DB::table('sessions')->where('user_id', $user->id)->when($exceptSession, fn ($q) => $q->where('id', '!=', $exceptSession))->delete();
        app(\App\Services\Realtime::class)->drop($user->id);
    }
}
