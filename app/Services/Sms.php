<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Sends SMS through the company KDTC has an account with (settings.sms, way). Each SMS costs money, so there is a limit for a day.
 * Another company: one more line in WAYS and one more method like beem(). Which notices go by SMS is decided in SmsNotices.
 */
class Sms
{
    /** The companies, and whether a registered sender name is needed. */
    public const WAYS = ['africastalking' => false, 'beem' => true, 'nextsms' => true];

    /** How many numbers go in one call. */
    public const MANY = 100;

    public function setting(): array { return Setting::read('sms', ['on' => false, 'way' => 'africastalking', 'user' => null, 'key' => null, 'from' => null, 'limit' => 100, 'notices' => false, 'lang' => 'sw', 'parts' => 1, 'price' => null, 'events' => []]); }

    /** For the administrator's screen, without the key. */
    public function shown(): array { return ['ready' => $this->ready(), 'saved' => filled($this->setting()['key'])] + collect($this->setting())->only(['on', 'way', 'user', 'from'])->all(); }

    public function ready(): bool
    {
        $s = $this->setting();

        return $s['on'] && filled($s['user']) && (filled($s['from']) || ! self::WAYS[$s['way']]) && $this->key() !== null;
    }

    private function key(): ?string
    {
        try {
            return ($sealed = $this->setting()['key']) ? Crypt::decryptString($sealed) : null;
        } catch (DecryptException) {
            return null;
        }
    }

    /** One SMS to one person, now: a code or a test. @return string|null what went wrong, or null when it was accepted */
    public function send(User $to, string $text, string $event): ?string
    {
        if (! $this->ready()) {
            return __('SMS is not connected.');
        }
        $text = self::plain($text);
        if (SmsMessage::usedToday() + self::parts($text) > $this->setting()['limit']) {
            return __('Today\'s SMS limit was reached.');
        }
        $why = $this->post([$to->phone], $text)[$to->phone];
        SmsMessage::create(['user_id' => $to->id, 'to' => $to->phone, 'event' => $event, 'parts' => self::parts($text), 'status' => $why === null ? 'sent' : 'failed', 'problem' => $why]);

        return $why;
    }

    /** Only letters every phone and company counts as ordinary: one curly quote would make an SMS cost twice as much. */
    public static function plain(string $text): string { return trim(preg_replace('/\s+/', ' ', preg_replace('/[\[\]{}~^|\\\\`]/', ' ', Str::ascii(str_replace(['…', '→'], ['...', '-'], $text))))); }

    /** 160 letters in one; a longer one is cut in parts of 153, and each part is paid for. */
    public static function parts(string $text): int { return strlen($text) <= 160 ? 1 : (int) ceil(strlen($text) / 153); }

    /**
     * The same words to many.
     *
     * @param  array<int, string>  $phones  as +255…
     * @return array<string, string|null> for each phone what went wrong, or null
     */
    public function post(array $phones, string $text): array
    {
        try {
            return $this->{$this->setting()['way']}($phones, $text, $this->setting()) + array_fill_keys($phones, __('The SMS service did not mention this number.'));
        } catch (ConnectionException) {
            return array_fill_keys($phones, __('The SMS service did not answer. Try again.'));
        }
    }

    private function http(): PendingRequest { return Http::acceptJson()->connectTimeout(6)->timeout(12); }

    private function refused(array $phones, ?string $why): array { return array_fill_keys($phones, __('The SMS service refused: :why', ['why' => mb_strimwidth($why ?: '?', 0, 160, '…')])); }

    private function africastalking(array $phones, string $text, array $s): array
    {
        $server = $s['user'] === 'sandbox' ? 'api.sandbox.africastalking.com' : 'api.africastalking.com';
        $answer = $this->http()->asForm()->withHeaders(['apiKey' => $this->key()])->post("https://$server/version1/messaging", ['username' => $s['user'], 'to' => implode(',', $phones), 'message' => $text] + (filled($s['from']) ? ['from' => $s['from']] : []));
        $list = $answer->json('SMSMessageData.Recipients') ?: [];
        if (! $answer->successful() || ! $list) {
            return $this->refused($phones, (string) ($answer->json('SMSMessageData.Message') ?? ($answer->body() ?: $answer->status())));
        }
        $out = [];
        foreach ($list as $i => $one) {
            $phone = $one['number'] ?? $phones[$i] ?? null;
            $phone === null || $out[$phone] = in_array((int) ($one['statusCode'] ?? 0), [100, 101, 102], true) ? null : $this->refused([$phone], (string) ($one['status'] ?? ''))[$phone];
        }

        return $out;
    }

    /** Beem (beem.africa): the API key and the secret key, and a sender name they approved. */
    private function beem(array $phones, string $text, array $s): array
    {
        $answer = $this->http()->withBasicAuth($s['user'], $this->key())->post('https://apisms.beem.africa/v1/send', ['source_addr' => $s['from'], 'schedule_time' => '', 'encoding' => 0, 'message' => $text,
            'recipients' => array_map(fn ($p, $i) => ['recipient_id' => $i + 1, 'dest_addr' => ltrim($p, '+')], $phones, array_keys($phones))]);
        if ($answer->successful() && (int) $answer->json('code') === 100 && (count($phones) > 1 || (int) ($answer->json('valid') ?? 1) > 0)) {
            return array_fill_keys($phones, null);
        }

        return $this->refused($phones, (string) ($answer->json('message') ?? $answer->json('data.message') ?? ($answer->body() ?: $answer->status())));
    }

    /** NextSMS (nextsms.co.tz): the username and password of the account, and a sender name they approved. */
    private function nextsms(array $phones, string $text, array $s): array
    {
        $bare = array_map(fn ($p) => ltrim($p, '+'), $phones);
        $answer = $this->http()->withBasicAuth($s['user'], $this->key())->post('https://messaging-service.co.tz/api/sms/v1/text/single', ['from' => $s['from'], 'to' => count($bare) === 1 ? $bare[0] : $bare, 'text' => $text]);
        $list = $answer->json('messages') ?: [];
        if (! $answer->successful() || ! $list) {
            return $this->refused($phones, (string) ($answer->json('message') ?? $answer->json('requestError.serviceException.text') ?? ($answer->body() ?: $answer->status())));
        }
        $out = [];
        foreach ($list as $i => $one) {
            $phone = isset($one['to']) ? '+'.ltrim((string) $one['to'], '+') : ($phones[$i] ?? null);
            $phone === null || $out[$phone] = in_array(strtoupper((string) ($one['status']['groupName'] ?? '')), ['REJECTED', 'UNDELIVERABLE', 'EXPIRED'], true) ? $this->refused([$phone], (string) ($one['status']['description'] ?? $one['status']['name'] ?? ''))[$phone] : null;
        }

        return $out;
    }
}
