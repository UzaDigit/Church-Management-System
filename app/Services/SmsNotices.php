<?php

namespace App\Services;

use App\Models\Notice;
use App\Models\SmsMessage;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sends notices by SMS to the people the administrator chose, beside App\Services\Emails and in the same way: what one request brings waits here
 * until it is answered, then a person gets one SMS however many notices there were. An SMS stands on a locked phone, so a sensitive one
 * (config/notices.php quiet) says only what kind of notice it is. Nothing is tried again by itself, because a second try may be paid for twice.
 */
class SmsNotices
{
    /** @var array<int, array{ids: array<int, int>, event: string, item: array}> */
    private array $waiting = [];

    public function __construct(private Sms $sms) {}

    /** What the administrator chose, on top of the choices the system starts with. */
    public function setting(): array
    {
        $s = collect($this->sms->setting())->only(['notices', 'limit', 'lang', 'parts', 'price', 'events'])->all();
        $s['events'] = collect(config('notices.events'))->map(fn ($e, $key) => array_values(array_intersect($e['to'], $s['events'][$key] ?? self::start($key))))->all();

        return $s;
    }

    /** Ticked at the start: few, because each one costs. */
    public static function start(string $event): array { return array_values(array_intersect(config("notices.events.$event.to"), config("notices.sms.$event", []))); }

    public function add(array $ids, string $event, array $item): void { $this->waiting[] = compact('ids', 'event', 'item'); }

    public function flush(): void
    {
        [$waiting, $this->waiting] = [$this->waiting, []];
        if (! $waiting) {
            return;
        }
        try {
            $setting = $this->setting();
            if ($setting['notices'] && $this->sms->ready()) {
                ignore_user_abort(true);
                $this->deliver($this->write($waiting, $setting));
            }
        } catch (\Throwable $e) {
            report($e);   // the change itself is saved; an SMS problem must not spoil it
        }
    }

    /** The administrator asks for the failed and held ones of the last three days. */
    public function retry(): int
    {
        $room = $this->room($this->setting());
        $rows = SmsMessage::whereIn('status', ['failed', 'held'])->whereNotNull('text')->where('created_at', '>', now()->subDays(3))->orderBy('id')->limit(500)->get()->filter(function ($m) use (&$room) { return ($room -= $m->parts) >= 0; });
        // They count in today's limit, not in that of the day they failed.
        SmsMessage::whereIn('id', $rows->pluck('id'))->update(['created_at' => now(), 'status' => 'sending']);
        $this->deliver($rows);

        return SmsMessage::whereIn('id', $rows->pluck('id'))->where('status', 'sent')->count();
    }

    public function gets(User $user, string $event, array $setting): bool
    {
        return filled($user->phone) && $user->wants_sms && ! in_array($user->status, ['suspended', 'inactive'], true) && $user->sms_rule !== 'never'
            && ($user->sms_rule === 'always' || in_array($user->role, $setting['events'][$event] ?? [], true));
    }

    /** Some of the day's number is kept for password codes. */
    private function room(array $setting): int { return $setting['limit'] - SmsMessage::usedToday() - min(10, intdiv($setting['limit'], 10)); }

    private function write(array $waiting, array $setting): Collection
    {
        $users = User::whereIn('id', collect($waiting)->flatMap(fn ($w) => $w['ids'])->unique())->get()->keyBy('id');
        $order = array_flip(array_keys(config('notices.events')));
        $all = [];
        foreach ($waiting as $w) {
            foreach ($w['ids'] as $id) {
                if (($user = $users->get($id)) && $this->gets($user, $w['event'], $setting)) {
                    in_array([$w['event'], $w['item']], $all[$id] ?? [], true) || $all[$id][] = [$w['event'], $w['item']];
                }
            }
        }
        $room = $all ? $this->room($setting) : 0;
        $rows = collect($all)->map(function ($list) use ($order, $setting) {
            usort($list, fn ($a, $b) => $order[$a[0]] <=> $order[$b[0]]);   // the most important one is written, the rest are counted
            [$event, $item] = $list[0];

            return ['event' => $event, 'text' => self::words($event, $item, $setting, count($list) - 1)];
        })->sortBy(fn ($m) => $order[$m['event']])->map(function ($m, $id) use ($users, &$room) {
            $parts = Sms::parts($m['text']);
            $fits = $room >= $parts;
            $room -= $fits ? $parts : 0;

            return SmsMessage::create($m + ['user_id' => $id, 'to' => $users[$id]->phone, 'parts' => $parts, 'status' => $fits ? 'sending' : 'held']);
        });
        if ($rows->contains('status', 'held')) {
            $this->warn('Today\'s SMS limit was reached. Some notices were not sent by SMS.', 'Kikomo cha SMS cha leo kimefika. Baadhi ya taarifa hazikutumwa kwa SMS.');
        }

        return $rows->where('status', 'sending')->values();
    }

    /** What stands in the SMS, never longer than the administrator pays for. */
    public static function words(string $event, array $item, array $setting, int $more = 0): string
    {
        $sw = $setting['lang'] !== 'en';
        $text = $item[$sw ? 'sw' : 'en'];
        if (in_array($event, config('notices.quiet'), true)) {
            $kind = trim(explode(':', preg_replace('/\s*\([^)]*\)/', '', config("notices.events.$event.".($sw ? 'sw' : 'en'))))[0]);
            $text = $sw ? "una taarifa mpya ($kind). Fungua app ya KDTC uisome." : "you have a new notice ($kind). Open the KDTC app to read it.";
        }
        $end = $more ? ($sw ? " (+$more kwenye app)" : " (+$more in the app)") : '';

        return 'KDTC: '.Str::limit(Sms::plain($text), ($setting['parts'] > 1 ? 306 : 160) - 9 - strlen($end), '...').$end;
    }

    private function deliver(Collection $rows): void
    {
        $why = null;
        $end = microtime(true) + 25;
        foreach ($rows->groupBy('text')->flatMap(fn ($same) => $same->chunk(Sms::MANY)) as $some) {
            if (microtime(true) > $end) {
                SmsMessage::whereIn('id', $some->pluck('id'))->update(['status' => 'held', 'problem' => __('There was no time left. Press "Send" on the SMS page.')]);

                continue;
            }
            $answer = $this->sms->post($some->pluck('to')->unique()->values()->all(), $some->first()->text);
            foreach ($some as $row) {
                $row->update(['status' => $answer[$row->to] === null ? 'sent' : 'failed', 'problem' => $answer[$row->to]]);
            }
            // All of them refused: the account itself has a problem, such as no money left.
            $why = ! in_array(null, $answer, true) ? reset($answer) : $why;
        }
        if ($why) {
            $this->warn('SMS are not going out: '.$why, 'SMS hazitoki: '.$why);
        }
    }

    /** Tells administrators inside the app, once a day for each kind of problem. */
    private function warn(string $en, string $sw): void
    {
        if (! Notice::where('text_sw', 'like', mb_substr($sw, 0, 12).'%')->where('created_at', '>=', now()->startOfDay())->exists()) {
            foreach (User::active()->where('role', 'admin')->pluck('id') as $id) {
                Notice::create(['user_id' => $id, 'text_en' => mb_strimwidth($en, 0, 300, '…'), 'text_sw' => mb_strimwidth($sw, 0, 300, '…'), 'page' => 'sms']);
            }
        }
    }
}
