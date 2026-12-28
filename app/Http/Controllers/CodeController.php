<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Notice;
use App\Models\User;
use App\Services\Codes;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/** Six digits sent to a person: to choose a new password without help, or to show that the phone is theirs. */
class CodeController extends Controller
{
    public function __construct(private Codes $codes) {}

    /** The answer is the same whether the number has an account or not, and the sending happens after it, so nobody can find out who is a member. */
    public function forgot(Request $request)
    {
        abort_unless($this->codes->available(), 409, __('Ask the administrator for a temporary password.'));
        $phone = Phone::normalize($request->validate(['phone' => 'required|string|max:30'])['phone']);
        app()->terminating(function () use ($phone) {
            $user = User::where('phone', $phone)->whereNotIn('status', ['suspended', 'inactive'])->first();
            $user && $this->codes->send($user, 'password');
        });

        return $this->done(__('If this number has an account, a code is on its way.'));
    }

    public function reset(Request $request)
    {
        $data = $request->validate(['phone' => 'required|string|max:30', 'code' => ['required', 'string', 'regex:/^\s*\d{3}\s*\d{3}\s*$/'], 'password' => ['required', 'string', 'max:200', Password::defaults()]]);
        $user = User::where('phone', Phone::normalize($data['phone']))->whereNotIn('status', ['suspended', 'inactive'])->first();
        if (! $user || ! $this->codes->fits($user, 'password', preg_replace('/\D/', '', $data['code']))) {
            $this->refuse('code', __('This code is not right, or its time is over. Ask for a new one.'));
        }
        $user->update(['password' => $data['password'], 'must_change_password' => false]);
        AuthController::endSessions($user);
        Auth::login($user, true);
        $request->session()->regenerate();
        AuditEntry::record('Chose a new password with a code');
        Notice::send($user->id, 'Your password was changed. If it was not you, tell KDTC at once.', 'Nenosiri lako limebadilishwa. Kama si wewe, wajulishe KDTC mara moja.', 'profile', 'password', self: true);

        return $this->done(__('Password changed'));
    }

    public function checkPhone(Request $request)
    {
        $why = $this->codes->send($request->user(), 'phone');
        abort_if($why !== null, 502, (string) $why);

        return $this->done(__('Sent to :to', ['to' => $request->user()->phone]));
    }

    public function confirmPhone(Request $request)
    {
        $code = $request->validate(['code' => ['required', 'string', 'regex:/^\s*\d{3}\s*\d{3}\s*$/']])['code'];
        $user = $request->user();
        if (! $this->codes->fits($user, 'phone', preg_replace('/\D/', '', $code))) {
            $this->refuse('code', __('This code is not right, or its time is over. Ask for a new one.'));
        }
        $user->update(['phone_checked' => $user->phone]);

        return $this->done(__('Your phone number is confirmed.'));
    }
}
