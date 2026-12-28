<?php

namespace App\Support;

/**
 * The town and country an internet address belongs to, from a file kept beside the app (DB-IP City Lite, CC BY 4.0, MaxMind DB format).
 * Nothing about a member is sent anywhere. Only the few places of the file that are needed are read, so it costs almost no memory.
 */
class PlaceOfAddress
{
    private $file;

    private int $data = 0;

    /** @return array{city: ?string, region: ?string, country: ?string} country is its two letters */
    public static function of(?string $ip): array
    {
        $none = ['city' => null, 'region' => null, 'country' => null];
        $bytes = $ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? inet_pton($ip) : null;
        $path = rtrim((string) config('kdtc.places'), '/').'/dbip-city-ipv'.(strlen((string) $bytes) === 4 ? 4 : 6).'.mmdb';
        if (! $bytes || ! is_file($path)) {
            return $none;
        }
        $row = rescue(fn () => (new self)->find($path, $bytes), report: false);
        $name = fn ($v) => is_array($v) ? ($v['names']['en'] ?? null) : $v;

        return is_array($row) ? [
            'city' => self::clean($name($row['city'] ?? null)), 'region' => self::clean($row['state1'] ?? $name($row['subdivisions'][0] ?? null)),
            'country' => $row['country_code'] ?? $row['country']['iso_code'] ?? null,
        ] : $none;
    }

    private static function clean(mixed $s): ?string { return is_string($s) && trim($s) !== '' ? mb_substr(trim(preg_replace('/\s*\(.*$/', '', $s)), 0, 80) : null; }

    private function find(string $path, string $address): mixed
    {
        $this->file = fopen($path, 'rb');
        $size = filesize($path);
        fseek($this->file, max(0, $size - 131072));
        $end = stream_get_contents($this->file);
        $mark = strrpos($end, "\xab\xcd\xefMaxMind.com");
        $this->data = $size - strlen($end) + $mark + 14;
        [$about] = $this->value($this->data);
        $nodes = $about['node_count'];
        $bits = $about['record_size'];
        $step = intdiv($bits, 4);
        $node = 0;
        for ($i = 0; $i < strlen($address) * 8 && $node < $nodes; $i++) {
            $right = (ord($address[$i >> 3]) >> (7 - ($i & 7))) & 1;
            $b = array_values(unpack('C*', $this->bytes($node * $step, $step)));
            $node = match ($bits) {
                24 => $right ? $b[3] << 16 | $b[4] << 8 | $b[5] : $b[0] << 16 | $b[1] << 8 | $b[2],
                28 => $right ? ($b[3] & 15) << 24 | $b[4] << 16 | $b[5] << 8 | $b[6] : ($b[3] >> 4) << 24 | $b[0] << 16 | $b[1] << 8 | $b[2],
                32 => $right ? $b[4] << 24 | $b[5] << 16 | $b[6] << 8 | $b[7] : $b[0] << 24 | $b[1] << 16 | $b[2] << 8 | $b[3],
            };
        }
        if ($node <= $nodes) {
            return null;
        }
        $this->data = $nodes * $step + 16;

        return $this->value($node - $nodes + $nodes * $step)[0];
    }

    private function bytes(int $at, int $length): string
    {
        if ($length === 0) {
            return '';
        }
        fseek($this->file, $at);

        return fread($this->file, $length);
    }

    private function number(string $bytes): int { return $bytes === '' ? 0 : hexdec(bin2hex($bytes)); }

    /** @return array{0: mixed, 1: int} the value, and where the next one begins */
    private function value(int $at): array
    {
        $first = ord($this->bytes($at++, 1));
        $type = $first >> 5;
        if ($type === 1) {   // a pointer to a value that is written elsewhere
            $long = ($first >> 3) & 3;
            $n = $this->number($this->bytes($at, $long + 1));
            $to = $long === 3 ? $n : (($first & 7) << (8 * ($long + 1))) + $n + [0, 2048, 526336][$long];

            return [$this->value($this->data + $to)[0], $at + $long + 1];
        }
        if ($type === 0) {
            $type = ord($this->bytes($at++, 1)) + 7;
        }
        $size = $first & 31;
        if ($size > 28) {
            $more = $size - 28;
            $size = [29, 285, 65821][$more - 1] + $this->number($this->bytes($at, $more));
            $at += $more;
        }
        if ($type === 7 || $type === 11) {
            $all = [];
            for ($i = 0; $i < $size; $i++) {
                if ($type === 7) {
                    [$key, $at] = $this->value($at);
                    [$all[$key], $at] = $this->value($at);
                } else {
                    [$all[], $at] = $this->value($at);
                }
            }

            return [$all, $at];
        }
        if ($type === 14) {
            return [$size === 1, $at];
        }
        $raw = $this->bytes($at, $size);

        return [match ($type) { 2 => $raw, 3 => unpack('E', $raw)[1], 15 => unpack('G', $raw)[1], 5, 6, 8, 9 => $this->number($raw), default => null }, $at + $size];
    }
}
