<?php

namespace App\Services;

use App\Models\BiblePlan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reading the whole Bible. The calendar shares out the chapters not yet read when it began: every day some of the Old Testament
 * and some of the New, in order. Chapters may be read in any order; the member says what was read.
 */
class BibleReading
{
    private const RESTING = 14;   // days without reading before someone counts as stopped

    private const LATE = 3;       // days behind the calendar before someone counts as behind

    /** @return array<int, array<int, int>> the chapters of each day, from the day the calendar began */
    public function calendar(BiblePlan $plan, Collection $reads): array
    {
        $old = config('bible.old');
        $before = $reads->filter(fn ($day) => $day < $plan->started_on);
        [$one, $two] = [[], []];
        for ($chapter = 1; $chapter <= config('bible.all'); $chapter++) {
            if (! $before->has($chapter)) {
                $chapter <= $old ? $one[] = $chapter : $two[] = $chapter;
            }
        }
        $days = [];
        for ($d = 0; $d < $plan->days; $d++) {
            $days[] = [...$this->share($one, $d, $plan->days), ...$this->share($two, $d, $plan->days)];
        }

        return $days;
    }

    /** How many chapters the first days take together. Rounded up, so the first day has both Testaments. */
    private function until(int $day, int $chapters, int $days): int { return (int) ceil($day * $chapters / $days); }

    private function share(array $chapters, int $day, int $days): array
    {
        $from = $this->until($day, count($chapters), $days);

        return array_slice($chapters, $from, $this->until($day + 1, count($chapters), $days) - $from);
    }

    /** Progress of many people with one question to the database. @return Collection<int, array> by user id */
    public function progress(Collection $plans): Collection
    {
        $today = now()->toDateString();
        $old = config('bible.old');
        $rows = DB::table('bible_reads as r')->join('bible_plans as p', 'p.user_id', '=', 'r.user_id')->whereIn('r.user_id', $plans->pluck('user_id'))->groupBy('r.user_id')
            ->selectRaw("r.user_id, count(*) as total, sum(case when chapter <= $old then 1 else 0 end) as old, sum(case when r.read_on < p.started_on then 1 else 0 end) as before_all, sum(case when r.read_on < p.started_on and chapter <= $old then 1 else 0 end) as before_old, sum(case when r.read_on > ? then 1 else 0 end) as lately, max(r.read_on) as last_on", [now()->subDays(28)->toDateString()])->get()->keyBy('user_id');

        return $plans->keyBy('user_id')->map(function (BiblePlan $p) use ($rows, $today, $old) {
            $r = $rows->get($p->user_id);
            $all = config('bible.all');
            [$read, $readOld] = [(int) ($r->total ?? 0), (int) ($r->old ?? 0)];
            [$beforeAll, $beforeOld] = [(int) ($r->before_all ?? 0), (int) ($r->before_old ?? 0)];
            // What the calendar asked for up to yesterday, against what was read since it began.
            $gone = min($p->days, max(0, (int) Carbon::parse($p->started_on)->diffInDays($today)));
            $due = $this->until($gone, $old - $beforeOld, $p->days) + $this->until($gone, $all - $old - $beforeAll + $beforeOld, $p->days);
            $behind = $due - ($read - $beforeAll);
            $daily = max(0.01, ($all - $beforeAll) / $p->days);
            $late = (int) round($behind / $daily);
            $last = $r->last_on ?? null;
            // The pace of the last four weeks, or since the beginning when that is shorter.
            $span = min(28, max(1, (int) Carbon::parse($p->first_on)->diffInDays($today) + 1));
            $pace = (int) ($r->lately ?? 0) / $span;
            $resting = (int) Carbon::parse($last ?? $p->started_on)->diffInDays($today) >= self::RESTING;

            return [
                'since' => $p->first_on, 'started_on' => $p->started_on, 'days' => $p->days, 'ends_on' => Carbon::parse($p->started_on)->addDays($p->days - 1)->toDateString(), 'times' => $p->times, 'finished_on' => $p->finished_on,
                'read' => $read, 'old' => $readOld, 'new' => $read - $readOld, 'left' => $all - $read, 'percent' => floor($read / $all * 1000) / 10,
                'late' => $late, 'last_on' => $last, 'pace' => round($pace, 1), 'expected_on' => $read < $all && $pace > 0 ? now()->addDays(min(36500, (int) ceil(($all - $read) / $pace)))->toDateString() : null,
                'status' => $read >= $all ? 'finished' : ($resting ? 'stopped' : ($late >= self::LATE ? 'behind' : 'on_time')),
            ];
        });
    }

    /** @return Collection<int, string> chapter => day it was read */
    public function reads(int $userId): Collection { return DB::table('bible_reads')->where('user_id', $userId)->orderBy('chapter')->pluck('read_on', 'chapter'); }

    /** Days in a row with some reading, up to today or yesterday. */
    public function streak(Collection $reads): int
    {
        $days = $reads->unique()->flip();
        $day = now();
        if (! $days->has($day->toDateString())) {
            $day = $day->subDay();
        }
        for ($n = 0; $days->has($day->toDateString()); $n++) {
            $day = $day->subDay();
        }

        return $n;
    }

    /** Is there something left of today's portion? For the number beside the menu. */
    public function waits(User $user): bool
    {
        $plan = BiblePlan::find($user->id);
        if (! $plan || $plan->finished_on) {
            return false;
        }
        $day = (int) Carbon::parse($plan->started_on)->diffInDays(now()->toDateString());
        $reads = $this->reads($user->id);

        return collect($this->calendar($plan, $reads)[$day] ?? [])->contains(fn ($c) => ! $reads->has($c));
    }

    /** Chapters read in each of the last weeks. @return array<int, array{from: string, chapters: int, people: int}> */
    public function weeks(?int $userId = null, int $weeks = 10): array
    {
        $start = now()->startOfWeek(Carbon::SUNDAY)->subWeeks($weeks - 1);
        $rows = DB::table('bible_reads')->join('users', 'users.id', '=', 'bible_reads.user_id')->where('users.status', 'active')->where('read_on', '>=', $start->toDateString())->when($userId, fn ($q) => $q->where('user_id', $userId))->groupBy('read_on', 'user_id')->selectRaw('read_on, user_id, count(*) as n')->get();

        return collect(range(0, $weeks - 1))->map(function ($w) use ($start, $rows) {
            [$from, $to] = [$start->copy()->addWeeks($w)->toDateString(), $start->copy()->addWeeks($w)->addDays(6)->toDateString()];
            $mine = $rows->filter(fn ($r) => $r->read_on >= $from && $r->read_on <= $to);

            return ['from' => $from, 'chapters' => (int) $mine->sum('n'), 'people' => $mine->unique('user_id')->count()];
        })->all();
    }
}
