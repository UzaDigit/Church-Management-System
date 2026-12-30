<?php

namespace App\Http\Controllers;

use App\Models\Absence;
use App\Models\Activity;
use App\Models\ClassWeek;
use App\Models\Lesson;
use App\Models\StudyClass;
use App\Models\User;
use App\Services\ClassClock;
use App\Services\ClassProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The office operator's list. Members put their own names on it: by saying they will attend an event, or by enrolling in a class.
 * The operator only ticks who really came. Each tick is saved by itself, so two people can work on the same list.
 */
class AttendanceController extends Controller
{
    public function index(Request $request, ClassClock $clock)
    {
        $clock->tick();
        abort_unless($request->user()->takesAttendance(), 403);
        $day = $request->validate(['date' => 'nullable|date_format:Y-m-d'])['date'] ?? now()->toDateString();
        $lessons = Lesson::get()->keyBy('week');
        $person = fn (User $u, array $more) => $u->only(['id', 'name', 'phone', 'department_id']) + $more;
        // Those who said they would not come are at the end of the list, with the reason.
        $said = Absence::with('user:id,name,phone,department_id')->where(fn ($q) => $q->whereHas('activity', fn ($q) => $q->where('starts_on', '<=', $day)->whereRaw('coalesce(ends_on, starts_on) >= ?', [$day]))->orWhereHas('week', fn ($q) => $q->where('held_on', $day)))->get();
        $away = fn (string $column, int $id) => $said->where($column, $id)->filter(fn ($x) => $x->user)->values();
        $list = fn ($people, $gone) => $people->map(fn ($p) => $p + ['away' => $gone->firstWhere('user_id', $p['id'])?->only(['reason', 'note'])])->concat($gone->reject(fn ($x) => $people->contains('id', $x->user_id))->map(fn ($x) => $person($x->user, ['listed' => true, 'came' => false, 'away' => $x->only(['reason', 'note'])])))->sortBy(fn ($p) => $p['away'] && ! $p['came'])->values();

        $events = Activity::with('people:id,name,phone,department_id')->where('cancelled', false)->where('month_only', false)->where('starts_on', '<=', $day)
            ->where(fn ($q) => $q->where('starts_on', $day)->orWhere('ends_on', '>=', $day))->orderBy('start_time')->get()
            ->map(fn (Activity $a) => ['type' => 'event', 'id' => $a->id, 'title_sw' => $a->title_sw, 'title_en' => $a->title_en, 'time' => $a->start_time, 'can_tick' => $a->starts_on <= now()->toDateString(),
                'people' => $list($a->people->filter(fn ($u) => $u->pivot->going || $u->pivot->attended)->sortBy('name')->values()->map(fn ($u) => $person($u, ['listed' => (bool) $u->pivot->going, 'came' => (bool) $u->pivot->attended])), $away('activity_id', $a->id))]);

        $weeks = ClassWeek::with(['studyClass.students:id,name,phone,department_id', 'claims:id'])->where('held_on', $day)->whereHas('studyClass', fn ($q) => $q->where('is_open', true)->orWhereIn('id', ClassProgress::marks()->select('study_class_id')))->get();
        $took = $weeks->mapWithKeys(fn ($w) => [$w->id => ClassProgress::taken($w->studyClass, $w->studyClass->students->pluck('id'))]);
        $classes = $weeks->map(fn (ClassWeek $w) => ['type' => 'class', 'id' => $w->id] + $this->heading($w, $lessons) + [
            'class' => $w->studyClass->name, 'class_en' => $w->studyClass->english(), 'time' => $w->start_time ?? $w->studyClass->start_time, 'can_tick' => $w->mayBeMarked(),
            'people' => $list($w->studyClass->students->sortBy('name')->values()->map(fn ($u) => $person($u, ['listed' => true, 'came' => in_array($w->week, $took[$w->id][$u->id] ?? []), 'says' => $w->claims->contains('id', $u->id)])), $away('class_week_id', $w->id))]);

        return ['date' => $day, 'today' => now()->toDateString(), 'lists' => [...$classes, ...$events], 'waiting' => $this->waiting($lessons)];
    }

    /** "Week 3: topic", or only "Lesson 3" when it has no topic yet. */
    private function heading(ClassWeek $w, $lessons): array
    {
        [$en, $sw] = $w->studyClass->part($w->week);
        $words = $w->words($lessons);
        $join = fn ($part, $title) => $part === $title ? $part : "$part: $title";

        return ['title_sw' => $join($sw, $words['title_sw']), 'title_en' => $join($en, $words['title_en'])];
    }

    /** Days on which a student said they took a class and nobody has ticked them yet. */
    private function waiting($lessons)
    {
        $rows = self::unticked()->join('class_weeks', 'class_weeks.id', '=', 'class_claims.class_week_id')->groupBy('class_weeks.id', 'class_weeks.held_on')
            ->selectRaw('class_weeks.id, class_weeks.held_on as day, count(*) as total')->orderBy('class_weeks.held_on')->limit(30)->get();
        $weeks = ClassWeek::with('studyClass')->findMany($rows->pluck('id'))->keyBy('id');

        return $rows->map(fn ($r) => ['date' => $r->day, 'week' => $weeks[$r->id]->week, 'count' => (int) $r->total, 'class' => $weeks[$r->id]->studyClass->name, 'class_en' => $weeks[$r->id]->studyClass->english()] + $this->heading($weeks[$r->id], $lessons));
    }

    public static function unticked()
    {
        return DB::table('class_claims')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('lesson_progress')->join('class_weeks as cw', 'cw.week', '=', 'lesson_progress.week')->join('study_classes as sc', 'sc.id', '=', 'cw.study_class_id')->where('sc.kind', 'journey')->whereColumn('cw.id', 'class_claims.class_week_id')->whereColumn('lesson_progress.user_id', 'class_claims.user_id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('class_attendance as ca')->whereColumn('ca.class_week_id', 'class_claims.class_week_id')->whereColumn('ca.user_id', 'class_claims.user_id'));
    }

    /** One tick, or one tick taken away. Someone who came without putting their name down is added. */
    public function tick(Request $request, ClassProgress $progress)
    {
        abort_unless($request->user()->takesAttendance(), 403);
        $data = $request->validate(['type' => 'required|in:event,class', 'id' => 'required|integer', 'user_id' => 'required|integer', 'came' => 'required|boolean']);
        $member = User::active()->findOrFail($data['user_id']);

        if ($data['type'] === 'event') {
            $event = Activity::where('cancelled', false)->where('month_only', false)->findOrFail($data['id']);
            abort_if($event->starts_on > now()->toDateString(), 409, __('The day has not come yet.'));
            $event->people()->syncWithoutDetaching([$member->id => ['attended' => $data['came']]]);
        } else {
            $week = ClassWeek::with('studyClass')->findOrFail($data['id']);
            abort_unless($week->mayBeMarked(), 409, __('The day has not come yet.'));
            if ($data['came']) {
                $week->studyClass->students()->syncWithoutDetaching([$member->id]);
            }
            $progress->mark($week->studyClass, $week->week, $member, $data['came']);
        }

        return ['saved' => true];
    }
}
