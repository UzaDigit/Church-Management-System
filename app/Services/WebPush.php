<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Wakes a phone whose owner allowed notices (Web Push with VAPID keys, RFC 8030 and 8292). The push itself is empty: Google, Apple and Mozilla,
 * who carry it, learn nothing. The phone then asks KDTC what is new (public/sw.js).
 */
class WebPush
{
    /** Only the push services of the browsers, so nobody can make the server call another address. */
    private const HOSTS = '/^https:\/\/(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com|[a-z0-9-]+\.push\.apple\.com|[a-z0-9.-]+\.notify\.windows\.com)\//';

    public static function allowed(string $endpoint): bool { return (bool) preg_match(self::HOSTS, $endpoint); }

    /** The public key the browser needs. Made the first time. */
    public function publicKey(): string { return $this->keys()['public']; }

    /** @param array<int, int> $userIds */
    public function wake(array $userIds): void
    {
        $rows = $userIds ? DB::table('push_subscriptions')->whereIn('user_id', $userIds)->limit(1000)->get(['id', 'endpoint']) : collect();
        foreach ($rows->chunk(40) as $some) {
            $answers = Http::pool(fn (Pool $pool) => $some->map(fn ($r) => $pool->as((string) $r->id)->withHeaders($this->headers($r->endpoint))->connectTimeout(3)->timeout(6)->withBody('', 'application/octet-stream')->post($r->endpoint))->all());
            // The phone no longer wants them, or the app was removed.
            $gone = collect($answers)->filter(fn ($a) => $a instanceof \Illuminate\Http\Client\Response && in_array($a->status(), [403, 404, 410], true))->keys();
            $gone->isEmpty() || DB::table('push_subscriptions')->whereIn('id', $gone)->delete();
        }
    }

    /** @return array<string, string> */
    public function headers(string $endpoint): array
    {
        $keys = $this->keys();
        $part = parse_url($endpoint);
        $words = self::text(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])).'.'.self::text(json_encode(['aud' => "{$part['scheme']}://{$part['host']}", 'exp' => time() + 43200, 'sub' => config('app.url')], JSON_UNESCAPED_SLASHES));
        openssl_sign($words, $der, $keys['private'], OPENSSL_ALGO_SHA256);

        return ['Authorization' => 'vapid t='.$words.'.'.self::text(self::raw($der)).', k='.$keys['public'], 'TTL' => '86400', 'Urgency' => 'high', 'Topic' => 'kdtc-chat'];
    }

    /** @return array{public: string, private: string} */
    private function keys(): array
    {
        $saved = Setting::read('webpush');
        $private = isset($saved['private']) ? rescue(fn () => Crypt::decryptString($saved['private']), report: false) : null;
        if (! $private) {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            openssl_pkey_export($key, $private);
            $ec = openssl_pkey_get_details($key)['ec'];
            $saved = ['public' => self::text("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)), 'private' => Crypt::encryptString($private)];
            Setting::updateOrCreate(['key' => 'webpush'], ['value' => $saved]);
            DB::table('push_subscriptions')->delete();   // they belong to the old key
        }

        return ['public' => $saved['public'], 'private' => $private];
    }

    private static function text(string $bytes): string { return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '='); }

    /** OpenSSL gives the two numbers in DER; a JWT wants them side by side, 32 bytes each. */
    private static function raw(string $der): string
    {
        $at = 2;
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$at + 1]);
            $out .= str_pad(ltrim(substr($der, $at + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += 2 + $length;
        }

        return $out;
    }
}
