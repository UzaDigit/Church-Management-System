<?php

namespace App\Services;

use App\Models\Email;
use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/** Sends email over the web with Brevo (api.brevo.com), because hosting plans often block the usual email ports. The administrator sets it up once. */
class Mailer
{
    public function setting(): array { return Setting::read('mail', ['key' => null, 'from' => null, 'name' => 'KDTC']); }

    public function ready(): bool { return $this->key() !== null && filled($this->setting()['from']); }

    private function key(): ?string
    {
        try {
            return ($sealed = $this->setting()['key']) ? Crypt::decryptString($sealed) : null;
        } catch (DecryptException) {
            return null;
        }
    }

    /** One email with a file. @return string|null what went wrong, or null when it was accepted */
    public function send(string $to, string $name, string $subject, string $html, string $file, string $fileName): ?string
    {
        return $this->post(['to' => [['email' => $to, 'name' => $name]], 'subject' => $subject, 'htmlContent' => $html, 'attachment' => [['content' => base64_encode($file), 'name' => $fileName]]], 25)['why'];
    }

    /**
     * The same notice to one or many people, in one call; nobody sees the others. Brevo refuses a key it has seen in the last half hour,
     * so trying again after a lost answer does not send twice.
     *
     * @param  Collection<int, Email>  $rows
     * @return array{ok: bool, again: bool, status: int, why: ?string}
     */
    public function notify(Collection $rows, string $key): array
    {
        $items = $rows->first()->items;
        // Brevo reads {{ }} as its own; nobody's words may use that.
        $plain = fn (string $text) => str_replace(['{{', '{%'], ['{ {', '{ %'], $text);
        $answer = $this->post([
            'subject' => mb_strimwidth($plain($items[0]['sw']), 0, 140, '…'),
            'htmlContent' => str_replace('NAME-HERE', '{{params.name}}', $plain(view('emails.notice', ['items' => $items])->render())),
            'messageVersions' => $rows->map(fn (Email $r) => ['to' => [['email' => $r->to, 'name' => $r->name]], 'params' => ['name' => e($plain($r->name))]])->values()->all(),
            'headers' => ['idempotencyKey' => $key], 'tags' => [$rows->first()->event],
        ], 8);

        return $answer['code'] === 'duplicate_parameter' ? ['ok' => true, 'why' => null] + $answer : $answer;
    }

    private function post(array $mail, int $seconds): array
    {
        $from = $this->setting();
        try {
            $answer = Http::withHeaders(['api-key' => $this->key(), 'accept' => 'application/json'])->timeout($seconds)->post('https://api.brevo.com/v3/smtp/email', ['sender' => ['name' => $from['name'] ?: 'KDTC', 'email' => $from['from']]] + $mail);
        } catch (ConnectionException) {
            return ['ok' => false, 'again' => true, 'status' => 0, 'code' => null, 'why' => __('The email service did not answer. Try again.')];
        }
        $ok = $answer->successful();

        return ['ok' => $ok, 'again' => $answer->serverError() || $answer->status() === 429, 'status' => $answer->status(), 'code' => $answer->json('code'),
            'why' => $ok ? null : __('The email service refused: :why', ['why' => mb_strimwidth((string) ($answer->json('message') ?? $answer->status()), 0, 160, '…')])];
    }
}
