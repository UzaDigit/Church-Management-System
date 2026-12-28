<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Tells the open screens at once. The small server beside the app (realtime/server.js) holds the connections; it hears only from here.
 * If it does not answer, nothing is lost: the screens ask for news themselves.
 */
class Realtime
{
    public function ready(): bool { return (bool) config('kdtc.realtime.url'); }

    /** @param array<int, int>|string $to ids of people, or '*' for everyone connected */
    public function send(array|string $to, string $event, array $data): void
    {
        if ($this->ready() && $to !== []) {
            DB::afterCommit(fn () => $this->post('/publish', ['to' => is_array($to) ? array_values(array_unique($to)) : $to, 'event' => $event, 'data' => $data]));
        }
    }

    /** Closes a person's connections, for example when the account is suspended. */
    public function drop(int $id): void { $this->ready() && DB::afterCommit(fn () => $this->post('/drop', ['id' => $id])); }

    private function post(string $path, array $data): void
    {
        rescue(fn () => Http::withHeaders(['X-Key' => config('kdtc.realtime.key')])->connectTimeout(1)->timeout(2)->post(config('kdtc.realtime.url').$path, $data), report: false);
    }
}
