<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ClassWeek;
use App\Models\Lesson;
use App\Models\WeeklySession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * An event of every week may repeat the topic of another day, as Thursday online repeats Sunday. Each coming Thursday then carries the title of what
 * is on the calendar on the Sunday before it (and its words and pictures, ProgrammeController::card). One day may be given another topic, or its own.
 * The title is written on the day itself, so every page, notice and report says the same; days that have passed are never touched.
 */
class Topics
{
    /** Something on the calendar changed in this request. Set by the models (AppServiceProvider) and by WeeklySchedule. */
    public static bool $stale = false;

    public static function refresh(): void
    {
        if (self::$stale) {
            self::$stale = false;
            app(self::class)->sync();
        }
    }

    /** The day whose topic this one repeats: the nearest such weekday before it. */
    public static function day(string $on, int $weekday): string
    {
        $d = Carbon::parse($on);

        return $d->subDays(($d->dayOfWeek - $weekday + 7) % 7 ?: 7)->toDateString();
    }

    public function sync(): void
    {
        $sessions = WeeklySession::get()->keyBy('id');
        $days = Activity::whereNotNull('weekly_session_id')->where('cancelled', false)->where('starts_on', '>=', now()->toDateString())->where(fn ($q) => $q->whereNotNull('topic')->orWhereIn('weekly_session_id', $sessions->whereNotNull('topic_from')->keys()))->orderBy('starts_on')->get();
        if ($days->isEmpty()) {
            return;
        }
        $there = $this->on($days->filter(fn ($a) => $sessions[$a->weekly_session_id]->topic_from !== null)->map(fn ($a) => self::day($a->starts_on, $sessions[$a->weekly_session_id]->topic_from))->unique()->values()->all());
        foreach ($days as $a) {
            $s = $sessions[$a->weekly_session_id];
            // A day that was given its own name before any of this keeps it.
            $own = $a->topic_of === 'own' || ($a->topic === null && $a->topic_of === null && $a->title_sw !== $s->title_sw);
            $list = $own || $s->topic_from === null ? collect() : ($there[self::day($a->starts_on, $s->topic_from)] ?? collect());
            $x = $list->firstWhere('key', $a->topic_of) ?? $list->first();
            $row = ['topic' => $x['key'] ?? null] + ($own ? [] : ['title_sw' => $x['title_sw'] ?? $s->title_sw, 'title_en' => $x['title_en'] ?? $s->title_en]);
            if ($row != $a->only(array_keys($row))) {
                DB::table('activities')->where('id', $a->id)->update($row);
            }
        }
    }

    /**
     * What may be repeated from each of these days, the likeliest first: the event of every week, then a lesson of a class, then a special event.
     * A meeting that is not for the public page is never passed on.
     */
    private function on(array $days): Collection
    {
        $events = Activity::whereIn('starts_on', $days)->where('cancelled', false)->where('month_only', false)->where(fn ($q) => $q->where('is_public', true)->orWhereNotNull('weekly_session_id'))->orderBy('start_time')->orderBy('id')->get()
            ->map(fn ($a) => ['on' => $a->starts_on, 'key' => "event-$a->id", 'rank' => $a->weekly_session_id ? 0 : 2, 'title_sw' => $a->title_sw, 'title_en' => $a->title_en]);
        $usual = Lesson::get()->keyBy('week');
        $lessons = ClassWeek::with('studyClass')->whereIn('held_on', $days)->where(fn ($q) => $q->whereHas('studyClass', fn ($q) => $q->where('is_open', true))->orWhere('held_on', '<', now()->toDateString()))->orderBy('id')->get()
            ->map(function (ClassWeek $w) use ($usual) {
                [$en, $sw] = $w->studyClass->part($w->week);
                $title = $w->words($usual);
                $say = fn ($class, $part, $words) => mb_strimwidth("$class, $part".($words && $words !== $part ? ": $words" : ''), 0, 180, '…');

                return ['on' => $w->held_on, 'key' => "class-$w->id", 'rank' => 1, 'title_sw' => $say($w->studyClass->name, $sw, $title['title_sw']), 'title_en' => $say($w->studyClass->english(), $en, $title['title_en'])];
            });

        return $events->concat($lessons)->sortBy('rank')->values()->groupBy('on');
    }
}
