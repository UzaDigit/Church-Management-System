<?php

namespace App\Services;

use App\Models\Email;
use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\ExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email as Message;

/**
 * Sends email through the sender KDTC chose. The administrator sets it up once, in one of two ways:
 * smtp  = any email account or company (server, port, username, password);
 * brevo = the web address of Brevo, for hosting that blocks the usual email ports.
 */
class Mailer
{
    private ?TransportInterface $smtp = null;

    public function setting(): array
    {
        return Setting::read('mail', ['way' => 'brevo', 'key' => null, 'from' => null, 'name' => 'KDTC', 'host' => null, 'port' => 587, 'user' => null]);
    }

    /** What the administrator's screen shows. The password or key itself never leaves the server. */
    public function shown(): array
    {
        $s = $this->setting();

        return ['ready' => $this->ready(), 'way' => $s['from'] ? $s['way'] : 'smtp'] + collect($s)->only(['from', 'name', 'host', 'port', 'user'])->all();
    }

    public function ready(): bool
    {
        $s = $this->setting();

        return $this->key() !== null && filled($s['from']) && ($s['way'] === 'brevo' || filled($s['host']));
    }

    /** Can the same words go to many people in one call? With SMTP every person is a message of their own. */
    public function sendsMany(): bool { return $this->setting()['way'] === 'brevo'; }

    private function key(): ?string
    {
        try {
            return ($sealed = $this->setting()['key']) ? Crypt::decryptString($sealed) : null;
        } catch (DecryptException) {
            return null;
        }
    }

    /** One email, with a file or without. @return string|null what went wrong, or null when it was accepted */
    public function send(string $to, string $name, string $subject, string $html, ?string $file = null, ?string $fileName = null): ?string
    {
        if (! $this->sendsMany()) {
            return $this->bySmtp($to, $name, $subject, $html, $file, $fileName)['why'];
        }

        return $this->post(['to' => [['email' => $to, 'name' => $name]], 'subject' => $subject, 'htmlContent' => $html] + ($file === null ? [] : ['attachment' => [['content' => base64_encode($file), 'name' => $fileName]]]), 25)['why'];
    }

    /**
     * The same notice to one or many people; nobody sees the others. Brevo refuses a key it has seen in the last half hour,
     * so trying again after a lost answer does not send twice.
     *
     * @param  Collection<int, Email>  $rows
     * @return array{ok: bool, again: bool, status: int, why: ?string}
     */
    public function notify(Collection $rows, string $key): array
    {
        $items = $rows->first()->items;
        $html = view('emails.notice', ['items' => $items])->render();
        if (! $this->sendsMany()) {
            $row = $rows->first();   // Emails::deliver gives them one by one

            return $this->bySmtp($row->to, $row->name, mb_strimwidth($items[0]['sw'], 0, 140, '…'), str_replace('NAME-HERE', e($row->name), $html));
        }
        // Brevo reads {{ }} as its own; nobody's words may use that.
        $plain = fn (string $text) => str_replace(['{{', '{%'], ['{ {', '{ %'], $text);
        $answer = $this->post([
            'subject' => mb_strimwidth($plain($items[0]['sw']), 0, 140, '…'),
            'htmlContent' => str_replace('NAME-HERE', '{{params.name}}', $plain($html)),
            'messageVersions' => $rows->map(fn (Email $r) => ['to' => [['email' => $r->to, 'name' => $r->name]], 'params' => ['name' => e($plain($r->name))]])->values()->all(),
            'headers' => ['idempotencyKey' => $key], 'tags' => [$rows->first()->event],
        ], 8);

        return $answer['code'] === 'duplicate_parameter' ? ['ok' => true, 'why' => null] + $answer : $answer;
    }

    /** Kept open while one request sends several. Port 465 is secure from the start; on the others the server must agree to encrypt. */
    protected function transport(): TransportInterface
    {
        if (! $this->smtp) {
            $s = $this->setting();
            $smtp = new EsmtpTransport($s['host'], (int) $s['port'], (int) $s['port'] === 465);
            $smtp->setUsername((string) ($s['user'] ?: $s['from']))->setPassword((string) $this->key());
            if ((int) $s['port'] !== 465) {
                $smtp->setRequireTls(! in_array($s['host'], ['127.0.0.1', 'localhost'], true));
            }
            $smtp->getStream()->setTimeout(10);
            $this->smtp = $smtp;
        }

        return $this->smtp;
    }

    private function bySmtp(string $to, string $name, string $subject, string $html, ?string $file = null, ?string $fileName = null): array
    {
        $s = $this->setting();
        $line = fn (?string $words) => trim(preg_replace('/[\r\n]+/', ' ', (string) $words));
        try {
            $mail = (new Message)->from(new Address($s['from'], $line($s['name'] ?: 'KDTC')))->to(new Address($to, $line($name)))->subject($line($subject))->html($html);
            $file === null || $mail->attach($file, $fileName, 'application/pdf');
            $this->transport()->send($mail);
        } catch (UnexpectedResponseException $e) {
            // 5xx about one address is only that person's; 53x is the username or the password.
            $code = $e->getCode();
            $status = $code >= 530 && $code <= 538 ? 401 : ($code >= 500 ? 400 : 503);

            return ['ok' => false, 'again' => $status === 503, 'status' => $status, 'code' => null, 'why' => __('The email service refused: :why', ['why' => mb_strimwidth($e->getMessage(), 0, 160, '…')])];
        } catch (ExceptionInterface $e) {
            $this->smtp = null;
            $login = str_contains($e->getMessage(), 'authenticate');

            return ['ok' => false, 'again' => ! $login, 'status' => $login ? 401 : 0, 'code' => null, 'why' => $login ? __('The email service did not accept the username or password.') : __('The email service did not answer. Try again.')];
        } catch (\Symfony\Component\Mime\Exception\ExceptionInterface|\InvalidArgumentException) {
            return ['ok' => false, 'again' => false, 'status' => 400, 'code' => null, 'why' => __('This email address is not right.')];
        }

        return ['ok' => true, 'again' => false, 'status' => 250, 'code' => null, 'why' => null];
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
