<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Sends SMS through Africa's Talking, once an administrator has put in KDTC's account. Each SMS costs money, so there is a limit for a day.
 * To use another company, change only post().
 */
class Sms
{
    public function setting(): array { return Setting::read('sms', ['on' => false, 'user' => null, 'key' => null, 'from' => null, 'limit' => 100, 'reminders' => false]); }

    public function shown(): array { return ['ready' => $this->ready(), 'saved' => filled($this->setting()['key']), 'today' => SmsMessage::usedToday()] + collect($this->setting())->except('key')->all(); }

    public function ready(): bool { return $this->setting()['on'] && filled($this->setting()['user']) && $this->key() !== null; }

    private function key(): ?string
    {
        try {
            return ($sealed = $this->setting()['key']) ? Crypt::decryptString($sealed) : null;
        } catch (DecryptException) {
            return null;
        }
    }

    /** @return string|null what went wrong, or null when it was accepted */
    public function send(User $to, string $text, string $event): ?string
    {
        if (! $this->ready()) {
            return __('SMS is not connected.');
        }
        if (SmsMessage::usedToday() >= $this->setting()['limit']) {
            return __('Today\'s SMS limit was reached.');
        }
        $why = $this->post($to->phone, $text);
        SmsMessage::create(['user_id' => $to->id, 'to' => $to->phone, 'event' => $event, 'status' => $why === null ? 'sent' : 'failed', 'problem' => $why]);

        return $why;
    }

    private function post(string $phone, string $text): ?string
    {
        $s = $this->setting();
        $server = $s['user'] === 'sandbox' ? 'api.sandbox.africastalking.com' : 'api.africastalking.com';
        try {
            $answer = Http::asForm()->withHeaders(['apiKey' => $this->key(), 'Accept' => 'application/json'])->timeout(10)
                ->post("https://$server/version1/messaging", ['username' => $s['user'], 'to' => $phone, 'message' => $text] + (filled($s['from']) ? ['from' => $s['from']] : []));
        } catch (ConnectionException) {
            return __('The SMS service did not answer. Try again.');
        }
        $one = $answer->json('SMSMessageData.Recipients.0');
        if ($answer->successful() && in_array((int) ($one['statusCode'] ?? 0), [100, 101, 102], true)) {
            return null;
        }

        return __('The SMS service refused: :why', ['why' => mb_strimwidth((string) ($one['status'] ?? $answer->json('SMSMessageData.Message') ?? $answer->body() ?: $answer->status()), 0, 160, '…')]);
    }
}
