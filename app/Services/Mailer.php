<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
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

    /** @return string|null what went wrong, or null when it was accepted */
    public function send(string $to, string $name, string $subject, string $html, string $file, string $fileName): ?string
    {
        $from = $this->setting();
        try {
            $answer = Http::withHeaders(['api-key' => $this->key(), 'accept' => 'application/json'])->timeout(25)->post('https://api.brevo.com/v3/smtp/email', [
                'sender' => ['name' => $from['name'] ?: 'KDTC', 'email' => $from['from']], 'to' => [['email' => $to, 'name' => $name]], 'subject' => $subject, 'htmlContent' => $html,
                'attachment' => [['content' => base64_encode($file), 'name' => $fileName]],
            ]);
        } catch (ConnectionException) {
            return __('The email service did not answer. Try again.');
        }

        return $answer->successful() ? null : __('The email service refused: :why', ['why' => mb_strimwidth((string) ($answer->json('message') ?? $answer->status()), 0, 200, '…')]);
    }
}
