<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\ClassWeek;
use App\Models\Lesson;
use App\Models\Notice;
use App\Models\Resource;
use App\Models\StudyClass;
use App\Models\User;
use App\Services\ClassProgress;
use App\Services\FileStorage;
use App\Services\Meetings;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Classes that walk through the ten weeks of Safari ya Kugundua Kusudi. The coordinator opens each week when its day comes;
 * members enrol themselves; a teacher confirms who took each class. Graduation: User::setWeeks.
 */
class ClassController extends Controller
{
    public function __construct(private ClassProgress $progress) {}

    public function index(Request $request)
    {
        $me = $request->user();
        $manage = $me->managesClasses();
        $lessons = Lesson::inOrder()->get(['week', 'title_sw', 'title_en', 'verse'])->keyBy('week');
        $classes = StudyClass::with(['teacher:id,name', 'students:id,name,weeks_completed,completed_on', 'students.certificate', 'weeks.teacher:id,name', 'weeks.resources', 'weeks.claims:id'])->orderByDesc('is_open')->orderByDesc('starts_on')
            ->when(! $manage, fn ($q) => $q->where(fn ($q) => $q->where('is_open', true)->orWhere('teacher_id', $me->id)->orWhereHas('weeks', fn ($w) => $w->where('teacher_id', $me->id))->orWhereHas('students', fn ($s) => $s->whereKey($me->id))))->get();
        $done = DB::table('lesson_progress')->whereIn('user_id', $classes->flatMap->students->pluck('id')->push($me->id)->unique())->get(['user_id', 'week'])->groupBy('user_id')->map->pluck('week');

        return [
            'my_weeks' => $done[$me->id] ?? [], 'needed' => config('kdtc.graduate_weeks'),
            'classes' => $classes->map(function (StudyClass $c) use ($me, $manage, $done, $lessons) {
                $enrolled = $c->students->contains('id', $me->id);
                $c->weeks->each->setRelation('studyClass', $c);
                $teaches = $c->weeks->contains(fn ($w) => $w->taughtBy($me));

                return $c->only(['id', 'name', 'centre_id', 'teacher_id', 'starts_on', 'is_open', 'enrolling']) + [
                    'teacher' => $c->teacher?->name, 'start_time' => $c->start_time, 'meeting_url' => $manage || $teaches ? $c->meeting_url : null, 'can_teach' => $teaches, 'enrolled' => $enrolled, 'count' => $c->students->count(),
                    'weeks' => $c->weeks->map(fn ($w) => $this->week($w, $c, $lessons, $me, $enrolled)),
                    // Fellow students are not listed to each other.
                    'students' => $teaches ? $c->students->sortBy('name')->values()->map(fn ($s) => $s->only(['id', 'name', 'weeks_completed', 'completed_on']) + ['weeks' => $done[$s->id] ?? [], 'certificate' => $s->certificate?->present()]) : [],
                ];
            }),
        ];
    }

    /** What this person may see of one week. The inside of a week that is not active goes only to those who teach it. */
    private function week(ClassWeek $w, StudyClass $c, Collection $lessons, User $me, bool $enrolled): array
    {
        $lesson = $lessons[$w->week] ?? null;
        $teach = $w->taughtBy($me);
        $row = ['week' => $w->week, 'title_sw' => $w->title ?? $lesson?->title_sw, 'title_en' => $w->title ?? $lesson?->title_en, 'verse' => $w->verse ?? $lesson?->verse,
            'held_on' => $w->held_on, 'teacher' => $w->teacher?->name ?? $c->teacher?->name, 'active' => $w->isActive(), 'ended' => $w->hasEnded(), 'picture' => $w->picture(), 'start_time' => $w->start_time ?? $c->start_time, 'online' => $c->is_open && ($w->meeting_url ?? $c->meeting_url) !== null, 'meeting' => Meetings::ofWeek($w, $me, $enrolled, $w->claims->contains('id', $me->id)), 'due' => ! $w->isActive() && ! $w->hasEnded() && $w->held_on <= now()->toDateString(), 'can_teach' => $teach];
        if ($w->isActive()) {
            $row += ['materials_count' => $w->resources->count(), 'claimed' => $w->claims->contains('id', $me->id)];
        }
        if ($teach || ($w->isActive() && $enrolled)) {
            $row += ['notes' => $w->notes, 'materials' => $w->resources->map(fn (Resource $r) => $r->present())->values()];
        }

        return $teach ? $row + ['id' => $w->id, 'own_link' => $w->meeting_url, 'own_time' => $w->start_time, 'teacher_id' => $w->teacher_id, 'claims' => $w->claims->pluck('id')] : $row;
    }

    public function save(Request $request, ?StudyClass $class = null)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $data = $request->validate(['name' => 'required|string|max:120', 'centre_id' => 'nullable|exists:centres,id', 'teacher_id' => 'nullable|exists:users,id', 'starts_on' => 'required|date_format:Y-m-d', 'is_open' => 'boolean', 'enrolling' => 'boolean', 'meeting_url' => Meetings::RULE, 'start_time' => 'nullable|required_with:meeting_url|date_format:H:i']);
        $before = $class?->teacher_id;
        $class = $class?->exists ? tap($class)->update($data) : StudyClass::create($data);
        if ($class->teacher_id && $class->teacher_id !== $before) {
            Notice::send($class->teacher_id, 'You teach the class: '.$class->name, 'Wewe ni mwalimu wa darasa: '.$class->name, 'classes', 'class_teacher');
        }
        if ($class->wasChanged('is_open')) {
            $this->graduate($class);
        }

        return $this->done(__('Saved'));
    }

    public function students(Request $request, StudyClass $class)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $ids = User::active()->whereIn('id', $request->validate(['ids' => 'present|array|max:2000', 'ids.*' => 'integer'])['ids'])->pluck('id');
        $changes = $class->students()->sync($ids);
        Notice::send($changes['attached'], 'You joined the class: '.$class->name, 'Umeongezwa kwenye darasa: '.$class->name, 'classes', 'class_joined');

        return $this->done(__('Saved'));
    }

    /** A member joins or leaves by themselves. */
    public function enrol(Request $request, StudyClass $class)
    {
        $me = $request->user();
        if ($request->validate(['in' => 'required|boolean'])['in']) {
            abort_unless($class->is_open && $class->enrolling, 409, __('This class is not taking new students.'));
            if ($class->students()->syncWithoutDetaching([$me->id])['attached']) {
                Notice::send([$class->teacher_id, ...User::allowed('classes')->pluck('id')], $me->name.' joined the class: '.$class->name, $me->name.' amejiunga na darasa: '.$class->name, 'classes', 'class_joined');
            }

            return $this->done(__('You have joined the class. Your name is on the attendance list.'));
        }
        $class->students()->detach($me->id);

        return $this->done(__('You have left the class'));
    }

    /** Topic, teacher and day by the coordinator; notes and library materials also by whoever teaches the week. */
    public function saveWeek(Request $request, StudyClass $class, int $week)
    {
        $row = $class->weeks()->where('week', $week)->firstOrFail();
        abort_unless($row->taughtBy($request->user()), 403);
        $data = $request->validate(['notes' => 'nullable|string|max:10000', 'resources' => 'array|max:60', 'resources.*' => ['integer', Rule::exists('resources', 'id')->where('for_class', false)], 'meeting_url' => Meetings::RULE, 'start_time' => 'nullable|date_format:H:i']);
        $changes = ['notes' => $data['notes'] ?? null] + array_intersect_key($data, ['meeting_url' => 1, 'start_time' => 1]);
        if (filled($data['meeting_url'] ?? null) && blank($data['start_time'] ?? null) && ! $class->start_time) {
            $this->refuse('start_time', __('Set the time the meeting begins.'));
        }
        if ($request->user()->managesClasses()) {
            $plan = $request->validate(['title' => 'nullable|string|max:160', 'verse' => 'nullable|string|max:120', 'teacher_id' => 'nullable|exists:users,id', 'held_on' => 'required|date_format:Y-m-d']);
            $lesson = Lesson::where('week', $week)->first();
            $title = trim($plan['title'] ?? '');
            $changes += ['held_on' => $plan['held_on'], 'teacher_id' => $plan['teacher_id'] ?? null,
                // The usual words are not copied, so they keep both languages.
                'title' => in_array($title, ['', $lesson?->title_sw, $lesson?->title_en], true) ? null : $title, 'verse' => in_array($plan['verse'] ?? null, [null, $lesson?->verse], true) ? null : $plan['verse']];
        }
        $before = $row->teacher_id;
        $row->update($changes);
        if ($row->teacher_id && $row->teacher_id !== $before) {
            Notice::send($row->teacher_id, "You will teach week $week of ".$class->name.' on '.$row->held_on, "Utafundisha wiki ya $week ya ".$class->name.', tarehe '.$row->held_on, 'classes', 'class_teacher');
        }
        if ($request->has('resources')) {
            $row->resources()->sync([...$data['resources'], ...$row->resources()->where('for_class', true)->pluck('resources.id')]);
        }

        return $this->done(__('Saved'));
    }

    /** The picture of the lesson, shown on the classes page and the public page. Empty takes it away. */
    public function picture(Request $request, StudyClass $class, int $week)
    {
        $row = $class->weeks()->where('week', $week)->firstOrFail();
        abort_unless($row->taughtBy($request->user()), 403);
        $data = $request->validate(['picture' => 'nullable|string|max:300000'])['picture'] ?? null;
        $picture = Picture::jpeg($data);
        if ($data && ! $picture) {
            $this->refuse('picture', __('This picture cannot be opened. Choose a JPG or PNG.'));
        }
        $picture ? DB::table('week_pictures')->updateOrInsert(['class_week_id' => $row->id], ['data' => $picture]) : DB::table('week_pictures')->where('class_week_id', $row->id)->delete();
        // The number changes each time, so nobody keeps seeing the old picture.
        $row->update(['picture_version' => $picture ? now()->timestamp : 0]);

        return $this->done(__('Saved'));
    }

    /** The coordinator opens a week to the students, or closes it again. */
    public function activate(Request $request, StudyClass $class, int $week)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $row = $class->weeks()->where('week', $week)->firstOrFail();
        $active = $request->validate(['active' => 'required|boolean'])['active'];
        if ($active === $row->isActive()) {
            return $this->done();
        }
        $row->update(['activated_at' => $active ? now() : null, 'activated_by' => $active ? $request->user()->id : null,
            // Closed before its day, it was only opened by mistake and is still to come.
            'ended_at' => ! $active && $row->held_on <= now()->toDateString() ? now() : null]);
        AuditEntry::record($active ? 'Opened class week' : 'Closed class week', $class->name.', '.$week);
        if ($active) {
            $lesson = Lesson::where('week', $week)->first();
            Notice::send($class->students()->pluck('users.id'), "Week $week is open: ".($row->title ?? $lesson?->title_en), "Wiki ya $week imefunguliwa: ".($row->title ?? $lesson?->title_sw), 'classes', 'class_week');
            if ($week === StudyClass::WEEKS) {
                $this->graduate($class);
            }
        }

        return $this->done($active ? __('Week :n is open to the students', ['n' => $week]) : ($row->hasEnded() ? __('Week :n has ended', ['n' => $week]) : __('Week :n is closed again', ['n' => $week])));
    }

    /** A student says they took this class. The teacher sees it and confirms. */
    public function claim(Request $request, StudyClass $class, int $week)
    {
        $me = $request->user();
        $row = $class->weeks()->where('week', $week)->firstOrFail();
        abort_unless($row->isActive() && $class->students()->whereKey($me->id)->exists(), 403);
        $request->validate(['done' => 'required|boolean'])['done'] ? $row->claims()->syncWithoutDetaching([$me->id => ['created_at' => now()]]) : $row->claims()->detach($me->id);

        return $this->done(__('Saved'));
    }

    /** The teacher confirms who took one week. */
    public function mark(Request $request, StudyClass $class)
    {
        $data = $request->validate(['week' => 'required|integer|min:1|max:10', 'ids' => 'present|array', 'ids.*' => 'integer']);
        $row = $class->weeks()->where('week', $data['week'])->firstOrFail();
        abort_unless($row->taughtBy($request->user()), 403);
        abort_unless($row->mayBeMarked(), 409, __('Open this week first.'));

        foreach ($class->students as $student) {
            $this->progress->mark($class, $row->week, $student, in_array($student->id, $data['ids']));
        }

        return $this->done(__('Saved'));
    }

    /** Takes a material out of the week. One added only for the class is deleted with its file. */
    public function removeMaterial(Request $request, StudyClass $class, int $week, Resource $resource, FileStorage $storage)
    {
        $row = $class->weeks()->where('week', $week)->firstOrFail();
        abort_unless($row->taughtBy($request->user()), 403);
        $row->resources()->detach($resource->id);
        if ($resource->for_class && ! $resource->classWeeks()->exists()) {
            $key = $resource->file_key;
            $resource->delete();
            if ($key && $storage->ready()) {
                $storage->delete($key);
            }
        }

        return $this->done(__('Removed'));
    }

    /** When the last week opens or the class ends, those with enough classes graduate. */
    private function graduate(StudyClass $class): void
    {
        $class->students()->get()->each(fn ($s) => $this->progress->update($s, $s->weeks_completed));
    }
}
