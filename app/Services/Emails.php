<?php

namespace App\Services;

use App\Models\Email;
use App\Models\Notice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sends notices by email, to the people the administrator chose. Notices of one request wait here until it is answered (see AppServiceProvider),
 * then one person gets one email, however many notices there were. There is no queue worker, so a failed one is tried again with the next.
 */
class Emails
{
    private const TRIES = 3;

    /** @var array<int, array{ids: array<int, int>, event: string, item: array}> */
    private array $waiting = [];

    public function __construct(private Mailer $mailer) {}

    /** What the administrator chose, on top of the choices the system starts with. */
    public function setting(): array
    {
        $saved = Setting::read('emails', ['on' => true, 'limit' => config('notices.limit'), 'events' => []]);
        $saved['events'] = collect(config('notices.events'))->map(fn ($e, $key) => array_values(array_intersect($e['to'], $saved['events'][$key] ?? $e['email'])))->all();

        return $saved;
    }

    public function add(array $ids, string $event, array $item): void { $this->waiting[] = compact('ids', 'event', 'item'); }

    public function flush(): void
    {
        [$waiting, $this->waiting] = [$this->waiting, []];
        if (! $waiting) {
            return;
        }
        try {
            $setting = $this->setting();
            if ($setting['on'] && $this->mailer->ready()) {
                ignore_user_abort(true);
                $rows = $this->write($waiting, $setting);
                $this->deliver($rows->concat($this->again()));
            }
        } catch (\Throwable $e) {
            report($e);   // the change itself is saved; an email problem must not spoil it
        }
    }

    /** The administrator asks for the failed and held ones of the last three days. */
    public function retry(): int
    {
        $rows = Email::whereIn('status', ['failed', 'held'])->whereNotIn('event', ['certificate', 'code'])->where('created_at', '>', now()->subDays(3))->orderBy('id')->limit(max(0, $this->setting()['limit'] - Email::usedToday()))->get();
        // They count in today's limit, not in that of the day they failed.
        Email::whereIn('id', $rows->pluck('id'))->update(['created_at' => now()]);
        $this->deliver($rows);

        return Email::whereIn('id', $rows->pluck('id'))->where('status', 'sent')->count();
    }

    public function gets(User $user, string $event, array $setting): bool
    {
        return filled($user->email) && $user->wants_email && ! in_array($user->status, ['suspended', 'inactive'], true) && $user->email_rule !== 'never'
            && ($user->email_rule === 'always' || in_array($user->role, $setting['events'][$event] ?? [], true));
    }

    private function write(array $waiting, array $setting): Collection
    {
        $users = User::whereIn('id', collect($waiting)->flatMap(fn ($w) => $w['ids'])->unique())->get()->keyBy('id');
        $order = array_flip(array_keys(config('notices.events')));
        $mail = [];
        foreach ($waiting as $w) {
            foreach ($w['ids'] as $id) {
                if (($user = $users->get($id)) && $this->gets($user, $w['event'], $setting)) {
                    $mail[$id] ??= ['event' => $w['event'], 'items' => []];
                    in_array($w['item'], $mail[$id]['items'], true) || $mail[$id]['items'][] = $w['item'];
                    if ($order[$w['event']] < $order[$mail[$id]['event']]) {
                        $mail[$id]['event'] = $w['event'];
                    }
                }
            }
        }
        $room = $setting['limit'] - ($mail ? Email::usedToday() : 0);
        $batches = [];
        $count = 0;
        $rows = collect($mail)->sortBy(fn ($m) => $order[$m['event']])->map(function ($m, $id) use ($users, &$room, &$batches, &$count) {
            $status = $room-- > 0 ? 'sending' : 'held';
            // The same words go to many people in one call (500 at most), so they share a batch.
            $batch = $batches[json_encode($m['items']).$status.intdiv($count++, 500)] ??= (string) Str::uuid();

            return Email::create($m + ['user_id' => $id, 'to' => $users[$id]->email, 'name' => $users[$id]->name, 'batch' => $batch, 'status' => $status]);
        });
        if ($rows->contains('status', 'held')) {
            $this->warn('Today\'s email limit was reached. Some notices were not emailed.', 'Kikomo cha barua pepe cha leo kimefika. Baadhi ya taarifa hazikutumwa kwa barua pepe.');
        }

        return $rows->where('status', 'sending')->values();
    }

    /** Failed because the service did not answer, at least five minutes ago. */
    private function again(): Collection
    {
        Email::where('created_at', '<', now()->subDays(90))->delete();

        return Email::whereIn('status', ['failed', 'sending'])->whereNotIn('event', ['certificate', 'code'])->where('attempts', '<', self::TRIES)->whereBetween('created_at', [now()->subDay(), now()->subMinutes(5)])->where('updated_at', '<', now()->subMinutes(5))->limit(200)->get();
    }

    private function deliver(Collection $rows): void
    {
        $why = null;
        $end = microtime(true) + 25;
        foreach ($rows->groupBy($this->mailer->sendsMany() ? 'batch' : 'id') as $some) {
            if (microtime(true) > $end) {
                break;   // tried again with the next email
            }
            $answer = $this->mailer->notify($some, $some->first()->batch);
            if (! $answer['ok'] && $answer['status'] === 400 && $some->count() > 1) {
                // One wrong address stops the whole call, so each goes alone.
                foreach ($some as $row) {
                    $row->update(['batch' => (string) Str::uuid()]);
                    $why = $this->note(collect([$row]), $this->mailer->notify(collect([$row]), $row->batch)) ?? $why;
                }

                continue;
            }
            $why = $this->note($some, $answer) ?? $why;
        }
        if ($why) {
            $this->warn('Emails are not going out: '.$why, 'Barua pepe hazitoki: '.$why);
        }
    }

    /** @return string|null the reason, when the service itself has a problem */
    private function note(Collection $rows, array $answer): ?string
    {
        foreach ($rows as $row) {
            $row->update(['status' => $answer['ok'] ? 'sent' : 'failed', 'problem' => $answer['ok'] ? null : $answer['why'], 'attempts' => $answer['ok'] || $answer['again'] ? $row->attempts + 1 : self::TRIES]);
        }

        return $answer['ok'] || $answer['status'] === 400 ? null : $answer['why'];
    }

    /** Tells administrators inside the app, once a day for each kind of problem. */
    private function warn(string $en, string $sw): void
    {
        $start = mb_substr($sw, 0, 20);
        if (! Notice::where('text_sw', 'like', $start.'%')->where('created_at', '>=', now()->startOfDay())->exists()) {
            foreach (User::active()->where('role', 'admin')->pluck('id') as $id) {
                Notice::create(['user_id' => $id, 'text_en' => mb_strimwidth($en, 0, 300, '…'), 'text_sw' => mb_strimwidth($sw, 0, 300, '…'), 'page' => 'emails']);
            }
        }
    }

    /** An answer to someone without an account, for example a church that applied. The switch and the daily limit count here too. */
    public function outsider(string $to, string $name, string $event, array $item): void
    {
        try {
            $setting = $this->setting();
            if ($setting['on'] && $this->mailer->ready() && Email::usedToday() < $setting['limit']) {
                $this->deliver(collect([Email::create(['to' => $to, 'name' => $name, 'event' => $event, 'items' => [$item], 'batch' => (string) Str::uuid()])]));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Sent at once because the administrator asked for it, whatever the choices for groups are. The switch and the daily limit still count.
     *
     * @return array<int, int> ids of the people it went to
     */
    public function now(Collection $users, string $event, array $item): array
    {
        $setting = $this->setting();
        if (! $setting['on'] || ! $this->mailer->ready()) {
            return [];
        }
        $rows = $users->take(max(0, $setting['limit'] - Email::usedToday()))->chunk(500)->flatMap(function ($some) use ($event, $item) {
            $batch = (string) Str::uuid();

            return $some->map(fn (User $u) => Email::create(['user_id' => $u->id, 'to' => $u->email, 'name' => $u->name, 'event' => $event, 'items' => [$item], 'batch' => $batch, 'status' => 'sending']));
        });
        $this->deliver($rows->values());

        return Email::whereIn('id', $rows->pluck('id'))->where('status', 'sent')->pluck('user_id')->all();
    }

    /** A certificate is sent by the administrator's own hand, but it counts in the day's number too. */
    public function certificateSent(User $user): void
    {
        Email::create(['user_id' => $user->id, 'to' => $user->email, 'name' => $user->name, 'event' => 'certificate', 'items' => [], 'status' => 'sent', 'attempts' => 1, 'batch' => (string) Str::uuid()]);
    }
}
