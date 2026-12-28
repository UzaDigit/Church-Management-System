<?php

namespace App\Services;

use DOMDocument;

/** The title and a few words of a page someone linked to. It never reads an address inside KDTC's own network. */
class LinkPreview
{
    public static function first(?string $text): ?string { return $text && preg_match('~https?://[^\s<>"]+~iu', $text, $m) ? rtrim($m[0], '.,;:!?)\'') : null; }

    /** @return array{url: string, site: string, title: string, about: ?string}|null */
    public function read(string $url): ?array
    {
        $at = $url;
        for ($i = 0; $i < 4; $i++) {
            if (! ($ip = $this->address($at))) {
                return null;
            }
            $part = parse_url($at);
            $port = $part['port'] ?? ($part['scheme'] === 'https' ? 443 : 80);
            [$html, $status, $type, $next] = $this->fetch($at, "{$part['host']}:$port:$ip");
            if ($status >= 300 && $status < 400 && $next) {
                $at = $next;   // checked again, like the first

                continue;
            }
            if ($status !== 200 || ! str_contains(strtolower((string) $type), 'html')) {
                return null;
            }

            return $this->words($html, $url, $part['host']);
        }

        return null;
    }

    /** At most 300 KB. The address that was checked is the one that is used, whatever the name says a moment later. */
    private function fetch(string $url, string $resolve): array
    {
        $html = '';
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_RESOLVE => [$resolve], CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6, CURLOPT_ENCODING => '',
            CURLOPT_PROXY => '', CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; KDTC link preview)', CURLOPT_HTTPHEADER => ['Accept: text/html'],
            CURLOPT_WRITEFUNCTION => function ($c, $piece) use (&$html) {
                $html .= $piece;

                return strlen($html) > 300000 ? 0 : strlen($piece);
            },
        ]);
        curl_exec($c);

        return [$html, curl_getinfo($c, CURLINFO_RESPONSE_CODE), curl_getinfo($c, CURLINFO_CONTENT_TYPE), curl_getinfo($c, CURLINFO_REDIRECT_URL)];
    }

    /** The public address of the page, or null when it is not one to visit. */
    private function address(string $url): ?string
    {
        $part = parse_url($url);
        if (! $part || ! in_array($part['scheme'] ?? '', ['http', 'https'], true) || ! isset($part['host']) || isset($part['user']) || ! in_array($part['port'] ?? 443, [80, 443], true)) {
            return null;
        }
        $all = filter_var($part['host'], FILTER_VALIDATE_IP) ? [$part['host']] : (gethostbynamel($part['host']) ?: []);
        foreach ($all as $ip) {
            if (! self::isPublic($ip)) {
                return null;
            }
        }

        return $all[0] ?? null;
    }

    public static function isPublic(string $ip): bool
    {
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) && ! preg_match('/^(100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|22[4-9]\.|23\d\.|192\.0\.0\.|198\.1[89]\.)/', $ip);
    }

    public function words(string $html, string $url, string $host): ?array
    {
        $page = new DOMDocument;
        @$page->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        $meta = [];
        foreach ($page->getElementsByTagName('meta') as $m) {
            $meta[strtolower($m->getAttribute('property') ?: $m->getAttribute('name'))] ??= trim($m->getAttribute('content'));
        }
        $clean = fn (?string $s, int $max) => ($s = trim(preg_replace('/\s+/u', ' ', (string) $s) ?? '')) === '' ? null : mb_strimwidth($s, 0, $max, '…');
        $title = $clean(($meta['og:title'] ?? '') ?: $page->getElementsByTagName('title')->item(0)?->textContent, 140);

        return $title ? ['url' => $url, 'site' => $clean(($meta['og:site_name'] ?? '') ?: preg_replace('/^www\./', '', $host), 60), 'title' => $title, 'about' => $clean(($meta['og:description'] ?? '') ?: ($meta['description'] ?? ''), 200)] : null;
    }
}
