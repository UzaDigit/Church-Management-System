<?php

namespace App\Services;

use App\Models\Email;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Six digits, sent to one person, good for a quarter of an hour and five tries. */
class Codes
{
    private const MINUTES = 15;

    private const TRIES = 5;

    public function __construct(private Mailer $mailer, private Sms $sms) {}

    /** By SMS when KDTC has it, because everyone has a phone; otherwise by email. @return string|null what went wrong */
    public function send(User $user, string $purpose): ?string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        DB::table('codes')->where('user_id', $user->id)->where('purpose', $purpose)->delete();
        DB::table('codes')->insert(['user_id' => $user->id, 'purpose' => $purpose, 'hash' => Hash::make($code), 'expires_at' => now()->addMinutes(self::MINUTES), 'created_at' => now(), 'updated_at' => now()]);

        $why = $this->sms->ready() ? $this->sms->send($user, "KDTC: namba yako ni $code. Inatumika kwa dakika ".self::MINUTES.'. Usimpe mtu yeyote.', 'code') : __('SMS is not connected.');
        if ($why !== null && $purpose === 'password' && filled($user->email) && $this->mailer->ready()) {
            $why = $this->mailer->send($user->email, $user->name, 'Namba ya kubadili nenosiri / Your KDTC password code', view('emails.code', ['name' => $user->name, 'code' => $code, 'minutes' => self::MINUTES])->render());
            // It counts in the day's number; the code itself is not written down.
            Email::create(['user_id' => $user->id, 'to' => $user->email, 'name' => $user->name, 'event' => 'code', 'attempts' => 3, 'batch' => (string) Str::uuid(), 'status' => $why === null ? 'sent' : 'failed', 'problem' => $why,
                'items' => [['sw' => 'Namba ya kubadili nenosiri', 'en' => 'Code to change the password', 'page' => 'profile']]]);
        }

        return $why;
    }

    /** True once; then the code is gone. */
    public function fits(User $user, string $purpose, string $code): bool
    {
        $row = DB::table('codes')->where('user_id', $user->id)->where('purpose', $purpose)->where('expires_at', '>', now())->latest('id')->first();
        // Counted before it is compared, so many tries at once do not get more than five.
        if (! $row || ! DB::table('codes')->where('id', $row->id)->where('tries', '<', self::TRIES)->increment('tries') || ! Hash::check($code, $row->hash)) {
            return false;
        }

        return DB::table('codes')->where('id', $row->id)->delete() === 1;
    }

    public function available(): bool { return $this->sms->ready() || $this->mailer->ready(); }
}
