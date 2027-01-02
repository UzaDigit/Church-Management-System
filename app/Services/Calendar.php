<?php

namespace App\Services;

use App\Http\Controllers\ProgrammeController;
use App\Models\Activity;
use App\Models\ClassWeek;
use App\Models\Lesson;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The one calendar of KDTC: the events (table activities: every week, or special) and the lessons of the classes, which are read from the
 * classes themselves, so a class that is moved moves here too. "This week" on the public page is read from it and is never filled in by hand.
 */
class Calendar
{
    /** Lessons of the classes between two days, for the calendar of members. */
    public function lessons(string $from, string $to, ?User $user = null): Collection
    {
        $mine = $user ? StudyClass::whereHas('students', fn ($q) => $q->whereKey($user->id))->pluck('id')->flip() : collect();

        return $this->weeks($from, $to)->map(fn (array $x) => $x['row'] + ['mine' => $mine->has($x['week']->study_class_id)])->values();
    }

    /** @return Collection<int, array{week: ClassWeek, row: array}> */
    private function weeks(string $from, string $to): Collection
    {
        // A lesson of a class that was ended stays in the past, where it was held, and leaves the days to come.
        $weeks = ClassWeek::with('studyClass')->whereBetween('held_on', [$from, $to])
            ->where(fn ($q) => $q->whereHas('studyClass', fn ($q) => $q->where('is_open', true))->orWhere('held_on', '<', now()->toDateString()))->orderBy('held_on')->orderBy('week')->get();
        $usual = $weeks->isEmpty() ? collect() : Lesson::get()->keyBy('week');

        return $weeks->map(function (ClassWeek $w) use ($usual) {
            $c = $w->studyClass;
            [$en, $sw] = $c->part($w->week);
            $title = $w->words($usual);
            $join = fn ($part, $words) => $words && $words !== $part ? "$part: $words" : $part;

            return ['week' => $w, 'row' => ['id' => $w->id, 'class' => $c->id, 'name' => $c->name, 'name_en' => $c->name_en, 'title_sw' => $c->name, 'title_en' => $c->english(), 'details_sw' => $join($sw, $title['title_sw']), 'details_en' => $join($en, $title['title_en']),
                'starts_on' => $w->held_on, 'start_time' => $w->start_time ?? $c->start_time, 'minutes' => $c->length(), 'enrolling' => $c->is_open && $c->enrolling]];
        });
    }

    /**
     * What stands on the public page: what is still to come this week, Monday to Sunday; when nothing is left, the next week that has something.
     *
     * @return array{when: string, from: string, to: string, rows: array} when: this, next or later
     */
    public function week(?User $user): array
    {
        $today = now()->toDateString();
        [$from, $to] = $this->bounds($today);
        $rows = $this->shown($today, $to, $user);
        $when = 'this';
        if (! $rows && $day = $this->nextDay($to)) {
            [$from, $end] = $this->bounds($day);
            $when = $from === Carbon::parse($to)->addDay()->toDateString() ? 'next' : 'later';
            $rows = $this->shown($from, $to = $end, $user);
        }

        return compact('when', 'from', 'to', 'rows');
    }

    private function bounds(string $day): array { return [Carbon::parse($day)->startOfWeek(Carbon::MONDAY)->toDateString(), Carbon::parse($day)->endOfWeek(Carbon::SUNDAY)->toDateString()]; }

    /** Events with a day of their own which visitors may see: every weekly one, and the special ones marked for the public page. */
    private function open() { return Activity::where('cancelled', false)->where('month_only', false)->where(fn ($q) => $q->where('is_public', true)->orWhereNotNull('weekly_session_id')); }

    private function nextDay(string $after): ?string
    {
        return collect([$this->open()->where('starts_on', '>', $after)->min('starts_on'), ClassWeek::where('held_on', '>', $after)->where('held_on', '<', now()->addYears(2)->toDateString())->whereHas('studyClass', fn ($q) => $q->where('is_open', true))->min('held_on')])->filter()->min();
    }

    private function shown(string $from, string $to, ?User $user): array
    {
        $events = $this->open()->with(['weeklySession', 'studyClass'])->where('starts_on', '<=', $to)->where(fn ($q) => $q->where('starts_on', '>=', $from)->orWhere('ends_on', '>=', $from))->get()
            ->map(fn (Activity $a) => ProgrammeController::card($a, $user));
        $lessons = $this->weeks($from, $to)->map(function (array $x) {
            $c = $x['week']->studyClass;
            $about = $x['week']->words(Lesson::get()->keyBy('week'));

            return ['kind' => 'class', 'key' => "class-{$x['week']->id}", 'about_sw' => $c->about ?? $about['about'], 'about_en' => $c->about_en ?? $c->about ?? $about['about_en'], 'ends_on' => null, 'month_only' => false, 'coordinator' => null, 'coordinator_phone' => null, 'online' => false, 'meeting' => null, 'sign' => null, 'going' => false,
                'class' => $c->only(['id', 'name', 'name_en', 'starts_on', 'enrolling'])] + $x['week']->pictures() + $x['row'];
        });

        return $events->concat($lessons)->sortBy([['starts_on', 'asc'], ['start_time', 'asc']])->values()->all();
    }
}
