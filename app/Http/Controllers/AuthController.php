<?php

namespace App\Http\Controllers;

use App\Models\Contribution;
use App\Models\Expense;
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
        if (Auth::user()->status === 'suspended') {
            Auth::logout();
            $this->refuse('phone', __('This account is suspended.'));
        }
        $request->session()->regenerate();

        return $this->done();
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'phone' => 'required|string|max:30', 'email' => 'nullable|email|max:190',
            'region' => 'required|string|max:60', 'church' => 'required|string|max:190',
            'department_id' => 'nullable|exists:departments,id', 'centre_id' => 'nullable|exists:centres,id', 'wants_class_id' => ['nullable', Rule::exists('study_classes', 'id')->where('is_open', true)->where('enrolling', true)], 'password' => ['required', 'string', 'max:200', Password::defaults()], 'agree' => 'accepted',
        ] + MemberDetail::rules(true));
        $about = array_intersect_key($data, config('about'));
        $data = array_diff_key($data, $about, ['agree' => 1]);
        $data['phone'] = self::uniquePhone($data['phone']);

        $user = DB::transaction(function () use ($data, $about) {
            $user = User::create($data + ['terms_accepted_at' => now(), 'role' => 'member', 'position' => 'member', 'status' => 'pending', 'joined_on' => now()->toDateString()]);
            MemberDetail::keep($user->id, $about);

            return $user;
        });
        Auth::login($user, true);
        $request->session()->regenerate();
        Notice::send(User::office('members'), "New member waiting for approval: {$user->name}, {$user->region}, {$user->phone}", "Mwanachama mpya anasubiri kuidhinishwa: {$user->name}, {$user->region}, {$user->phone}", 'members', 'member_new');

        return $this->done();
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
        $data = $request->validate(['name' => 'required|string|max:120', 'phone' => 'required|string|max:30', 'email' => 'nullable|email|max:190', 'region' => 'nullable|string|max:60', 'church' => 'nullable|string|max:190', 'wants_email' => 'boolean']);
        $data['phone'] = self::uniquePhone($data['phone'], $request->user()->id);
        $request->user()->update($data);

        return $this->done(__('Saved'));
    }

    /** The member's own answers about themselves. */
    public function about(Request $request)
    {
        MemberDetail::keep($request->user()->id, $request->validate(MemberDetail::rules(true)));

        return $this->done(__('Saved. Thank you, this helps KDTC to serve you.'));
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
    }
}
