<?php

namespace App\Http\Controllers;

use App\Models\Absence;
use App\Models\Activity;
use App\Models\ClassWeek;
use App\Models\Duty;
use App\Models\Lesson;
use App\Models\Notice;
use App\Models\User;
use App\Services\ClassProgress;
use App\Support\Choices;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Members say beforehand which events of the calendar and lessons of their classes they will miss, and why. The leaders are told at once and see it on the attendance list. */
class AbsenceController extends Controller
{
    /** How many lessons of each class can be told about. */
    private const LESSONS = 4;

    /** For the member: what can still be missed, with what was already said. */
    public function mine(Request $request)
    {
        return ['sessions' => $this->sessions($request->user())];
    }

    private function sessions(User $me): Collection
    {
        $today = now()->toDateString();
        $said = Absence::where('user_id', $me->id)->get();
        $about = fn (?Absence $a) => ['absence' => $a ? $a->only(['id', 'reason', 'note']) + ['seen' => $a->seen_at !== null] : null];
        // Every event of the coming year.
        $events = Activity::upcoming()->where('starts_on', '<=', now()->addYear()->toDateString())->get()
            ->map(fn ($a) => ['type' => 'event', 'series' => $a->weekly_session_id ? "weekly-$a->weekly_session_id" : 'special', 'id' => $a->id, 'on' => $a->starts_on, 'until' => $a->ends_on, 'month_only' => $a->month_only, 'time' => $a->start_time, 'title_sw' => $a->title_sw, 'title_en' => $a->title_en] + $about($said->firstWhere('activity_id', $a->id)));
        $weeks = ClassWeek::with('studyClass')->whereBetween('held_on', [$today, now()->addYear()->toDateString()])->whereHas('studyClass', fn ($q) => $q->where('is_open', true)->whereHas('students', fn ($q) => $q->whereKey($me->id)))->orderBy('held_on')->get();
        $lessons = Lesson::get()->keyBy('week');
        $lessonRows = $weeks->groupBy('study_class_id')->flatMap(function ($some) use ($me, $said, $about, $lessons) {
            $taken = ClassProgress::taken($some[0]->studyClass, [$me->id])[$me->id] ?? [];

            return $some->reject(fn ($w) => in_array($w->week, $taken))->take(self::LESSONS)->map(fn ($w) => ['type' => 'class', 'series' => "class-$w->study_class_id", 'id' => $w->id, 'class' => $w->study_class_id, 'on' => $w->held_on, 'time' => $w->start_time ?? $w->studyClass->start_time] + $this->words($w, $lessons) + $about($said->firstWhere('class_week_id', $w->id)));
        });

        $all = $events->concat($lessonRows)->sortBy([['on', 'asc'], ['time', 'asc']])->values();
        // The page offers only what comes next: of each weekly session, of each class, and of the special events. A later event can be chosen from the calendar.
        $next = $all->unique('series')->map(fn ($s) => $s['type'].'-'.$s['id'])->all();

        return $all->map(fn ($s) => $s + ['next' => in_array($s['type'].'-'.$s['id'], $next, true)]);
    }

    /** "Class: Week 3" */
    private function words(ClassWeek $w, $lessons): array
    {
        [$en, $sw] = $w->studyClass->part($w->week);
        $title = $w->words($lessons);
        $join = fn ($part, $words) => $words && $words !== $part ? "$part: $words" : $part;

        return ['title_sw' => $w->studyClass->name.', '.$join($sw, $title['title_sw']), 'title_en' => $w->studyClass->english().', '.$join($en, $title['title_en'])];
    }

    /** One or several events with one reason. Said again, the reason is changed. */
    public function store(Request $request)
    {
        $me = $request->user();
        abort_unless($me->isActive(), 403);
        $data = $request->validate(['items' => 'required|array|min:1|max:40', 'items.*' => 'required|string|max:30', 'reason' => ['required', Rule::in(Choices::open('absence'))], 'note' => 'nullable|string|max:500'],
            ['items.required' => __('Choose at least one event.')]);
        $all = $this->sessions($me)->keyBy(fn ($s) => $s['type'].'-'.$s['id']);
        $picked = collect($data['items'])->unique()->map(fn ($k) => $all[$k] ?? $this->refuse('items', __('One of these has passed. Choose again.')));
        if ($data['reason'] === 'other' && ! trim($data['note'] ?? '')) {
            $this->refuse('note', __('Write the reason in a few words.'));
        }
        DB::transaction(function () use ($picked, $me, $data) {
            foreach ($picked as $s) {
                Absence::updateOrCreate(['user_id' => $me->id, $s['type'] === 'event' ? 'activity_id' : 'class_week_id' => $s['id']], ['reason' => $data['reason'], 'note' => $data['note'] ?? null, 'seen_at' => null]);
            }
            DB::table('activity_user')->where('user_id', $me->id)->whereIn('activity_id', $picked->where('type', 'event')->pluck('id'))->update(['going' => false]);
        });
        $this->tell($me, $picked, $data['reason']);

        return $this->done(__('The leaders have been told. Thank you.'));
    }

    /** Everyone who takes attendance hears of it once; a teacher hears only of the lessons they teach. The note stays inside KDTC. */
    private function tell(User $me, Collection $picked, string $reason): void
    {
        $list = fn ($some, $lang) => $some->take(3)->map(fn ($s) => $s["title_$lang"].', '.date(($s['month_only'] ?? false) ? 'm/Y' : 'd/m/Y', strtotime($s['on'])))->implode('; ').($some->count() > 3 ? ($lang === 'sw' ? ', na vingine '.($some->count() - 3) : ', and '.($some->count() - 3).' more') : '');
        $serves = Duty::where('user_id', $me->id)->whereIn('activity_id', $picked->where('type', 'event')->pluck('id'))->where(fn ($q) => $q->whereNull('answer')->orWhere('answer', 'yes'))->exists();
        $send = fn ($ids, $some) => Notice::send(array_values(array_diff($ids, [$me->id])), "{$me->name} will not attend: {$list($some, 'en')}. Reason: ".Choices::word('absence', $reason, 'en').'.'.($serves ? ' They are on the serving roster that day.' : ''),
            "{$me->name} hatahudhuria: {$list($some, 'sw')}. Sababu: ".Choices::word('absence', $reason, 'sw').'.'.($serves ? ' Ana zamu ya kuhudumu siku hiyo.' : ''), 'absence-list', 'absence');
        $office = User::office('attendance');
        $send($office, $picked);
        $weeks = ClassWeek::with('studyClass:id,teacher_id')->findMany($picked->where('type', 'class')->pluck('id'));
        foreach ($weeks->flatMap(fn ($w) => array_map(fn ($t) => [$t, $w->id], array_unique(array_filter([$w->teacher_id, $w->studyClass->teacher_id]))))->groupBy(0) as $teacher => $rows) {
            in_array($teacher, $office) || $send([$teacher], $picked->where('type', 'class')->whereIn('id', $rows->pluck(1))->values());
        }
    }

    /** "I will come after all." */
    public function destroy(Request $request, Absence $absence)
    {
        $me = $request->user();
        abort_unless($absence->user_id === $me->id, 404);
        abort_if($absence->last() < now()->toDateString(), 409, __('That day has passed.'));
        $absence->delete();
        $s = $absence->activity ? $absence->activity->only(['title_sw', 'title_en']) : $this->words($absence->week, Lesson::get()->keyBy('week'));
        $day = date($absence->activity?->month_only ? 'm/Y' : 'd/m/Y', strtotime($absence->day()));
        $teachers = $absence->week ? array_filter([$absence->week->teacher_id, $absence->week->studyClass->teacher_id]) : [];
        Notice::send(array_values(array_diff(array_unique([...User::office('attendance'), ...$teachers]), [$me->id])), "{$me->name} will attend after all: {$s['title_en']}, $day.", "{$me->name} atahudhuria: {$s['title_sw']}, $day.", 'absence-list', 'absence');

        return $this->done(__('Good. The leaders know that you will come.'));
    }

    /** For the leaders: who will miss what, from a month ago on. Reading it marks it as seen, which the member is shown. */
    public function index(Request $request)
    {
        $me = $request->user();
        abort_unless(Absence::mayRead($me), 403);
        $lessons = Lesson::get()->keyBy('week');
        [$from, $to] = $this->dates($request);
        $rows = Absence::readBy($me)->between($from ?? ($request->boolean('past') ? '2000-01-01' : now()->subDays(31)->toDateString()), $to ?? now()->addYear()->toDateString())->with(['user:id,name,phone', 'activity', 'week.studyClass'])->get();
        $list = $rows->groupBy(fn ($a) => $a->activity_id ? "event-$a->activity_id" : "class-$a->class_week_id")->map(fn ($some, $key) => ['key' => $key, 'on' => $some[0]->day(), 'last' => $some[0]->last(), 'month_only' => (bool) $some[0]->activity?->month_only] + ($some[0]->activity ? $some[0]->activity->only(['title_sw', 'title_en']) : $this->words($some[0]->week, $lessons))
            + ['people' => $some->sortBy('user.name')->values()->map(fn ($a) => ['id' => $a->id, 'user_id' => $a->user_id, 'name' => $a->user->name, 'phone' => $a->user->phone, 'reason' => $a->reason, 'note' => $a->note, 'said_on' => $a->created_at->toDateString(), 'new' => $a->seen_at === null])])->sortBy('on')->values();
        Absence::whereIn('id', $rows->whereNull('seen_at')->pluck('id'))->where('user_id', '!=', $me->id)->update(['seen_at' => now()]);

        return ['today' => now()->toDateString(), 'list' => $list];
    }
}
