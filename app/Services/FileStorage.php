<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/** Short-lived signed addresses for private S3-compatible storage (AWS Signature Version 4). The browser talks to the storage directly. */
class FileStorage
{
    public function ready(): bool
    {
        $c = config('kdtc.storage');

        return $c['endpoint'] && $c['bucket'] && $c['key'] && $c['secret'];
    }

    public function sign(string $method, string $key, int $seconds, array $query = [], array $headers = [], ?string $time = null): string
    {
        $c = config('kdtc.storage');
        $path = '/'.$c['bucket'].'/'.implode('/', array_map('rawurlencode', explode('/', $key)));

        return $c['endpoint'].$path.'?'.self::query($method, parse_url($c['endpoint'], PHP_URL_HOST).(($port = parse_url($c['endpoint'], PHP_URL_PORT)) ? ":$port" : ''), $path, $seconds, $c['key'], $c['secret'], $c['region'], $time ?? gmdate('Ymd\THis\Z'), $query, $headers);
    }

    public static function query(string $method, string $host, string $path, int $seconds, string $id, string $secret, string $region, string $time, array $query = [], array $headers = []): string
    {
        $scope = substr($time, 0, 8)."/$region/s3/aws4_request";
        $headers = array_change_key_case($headers + ['host' => $host]);
        ksort($headers);
        $names = implode(';', array_keys($headers));
        $query += ['X-Amz-Algorithm' => 'AWS4-HMAC-SHA256', 'X-Amz-Credential' => "$id/$scope", 'X-Amz-Date' => $time, 'X-Amz-Expires' => (string) $seconds, 'X-Amz-SignedHeaders' => $names];
        ksort($query);
        $text = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $lines = implode('', array_map(fn ($k, $v) => "$k:".trim($v)."\n", array_keys($headers), $headers));
        $request = implode("\n", [$method, $path, $text, $lines, $names, 'UNSIGNED-PAYLOAD']);
        $key = 'AWS4'.$secret;
        foreach (explode('/', $scope) as $part) {
            $key = hash_hmac('sha256', $part, $key, true);
        }

        return $text.'&X-Amz-Signature='.hash_hmac('sha256', "AWS4-HMAC-SHA256\n$time\n$scope\n".hash('sha256', $request), $key);
    }

    /** Size in bytes, or null when the file is not there. */
    public function size(string $key): ?int
    {
        $response = Http::timeout(20)->head($this->sign('HEAD', $key, 300));

        return $response->successful() ? (int) $response->header('Content-Length') : null;
    }

    public function delete(string $key): void
    {
        rescue(fn () => Http::timeout(20)->delete($this->sign('DELETE', $key, 300)));
    }

    /** Writes, reads and deletes a small file. */
    public function check(): bool
    {
        $key = 'check/'.bin2hex(random_bytes(8)).'.txt';
        $put = Http::timeout(20)->withBody('KDTC', 'text/plain')->put($this->sign('PUT', $key, 300, [], ['content-type' => 'text/plain']));
        $right = $put->successful() && Http::timeout(20)->get($this->sign('GET', $key, 300))->body() === 'KDTC' && $this->size($key) === 4;
        $this->delete($key);

        return $right;
    }
}
