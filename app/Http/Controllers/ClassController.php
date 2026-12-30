<?php

namespace App\Http\Controllers;

use App\Support\Operating;
use App\Models\Activity;
use App\Models\AuditEntry;
use App\Models\ClassWeek;
use App\Models\Lesson;
use App\Models\Notice;
use App\Models\Resource;
use App\Models\Setting;
use App\Models\StudyClass;
use App\Models\User;
use App\Services\ClassClock;
use App\Services\ClassProgress;
use App\Services\FileStorage;
use App\Services\Meetings;
use App\Support\Agenda;
use App\Support\Clock;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Classes: Safari ya Kugundua Kusudi with its ten weeks, or one made from an area of training or a special programme with its own lessons. Administrators set everything here and
 * confirm who took each class (so does the office operator, AttendanceController); a teacher only sees. Members enrol themselves. Graduation: User::setWeeks.
 */
class ClassController extends Controller
{
    public function __construct(private ClassProgress $progress, private ClassClock $clock) {}

    public function index(Request $request)
    {
        $this->clock->tick();
        $me = $request->user();
        $manage = $me->managesClasses();
        $lessons = Lesson::inOrder()->get()->keyBy('week');
        $classes = StudyClass::with(['teacher:id,name', 'students:id,name,weeks_completed,completed_on', 'students.certificate', 'students.classCertificates', 'graduates:id', 'weeks.teacher:id,name', 'weeks.resources', 'weeks.claims:id', 'testResults', 'preTests:id,study_class_id,user_id,percent,taken_at'])->orderByDesc('is_open')->orderByRaw('case when starts_on >= ? then 1 else 0 end', [StudyClass::LATER])->orderByDesc('starts_on')->orderBy('id')
            ->when(! $manage, fn ($q) => $q->where(fn ($q) => $q->where('is_open', true)->orWhere('teacher_id', $me->id)->orWhereHas('weeks', fn ($w) => $w->where('teacher_id', $me->id))->orWhereHas('students', fn ($s) => $s->whereKey($me->id))))->get();
        $journey = ClassProgress::taken(new StudyClass, $classes->filter->isJourney()->flatMap->students->pluck('id')->push($me->id)->unique());

        return [
            'my_weeks' => $journey[$me->id] ?? [], 'needed' => Operating::get('graduate_weeks'),
            'classes' => $classes->map(function (StudyClass $c) use ($me, $manage, $journey, $lessons) {
                $done = $c->isJourney() ? $journey : ClassProgress::taken($c, $c->students->pluck('id'));
                $enrolled = $c->students->contains('id', $me->id);
                $c->weeks->each->setRelation('studyClass', $c);
                $graduated = $c->graduates->mapWithKeys(fn ($g) => [$g->id => $g->pivot->graduated_on]);
                $teaches = $c->weeks->contains(fn ($w) => $w->taughtBy($me));

                return $c->only(['id', 'name', 'name_en', 'centre_id', 'teacher_id', 'starts_on', 'is_open', 'enrolling', 'kind', 'about', 'about_en', 'lessons', 'every', 'minutes']) + $c->cover() + [
                    'needed' => $c->needed(), 'graduated_on' => $c->isJourney() ? $me->completed_on : $graduated[$me->id] ?? null, 'certificate' => $enrolled || $c->isJourney() ? $this->certificate($c, $c->students->firstWhere('id', $me->id) ?? $me) : null,
                    'length' => $c->length(), 'lengths' => Agenda::lengths($c->guide()),
                    'test' => $this->test($c, $me, $enrolled, count($done[$me->id] ?? []), $manage),
                    'own_cover' => (bool) $c->picture_version,
                    'my_weeks' => $done[$me->id] ?? [],
                    'last_on' => $c->weeks->max('held_on'),
                    'teacher' => $c->teacher?->name, 'start_time' => $c->start_time, 'meeting_url' => $manage || $teaches ? $c->meeting_url : null, 'can_teach' => $teaches, 'enrolled' => $enrolled, 'count' => $c->students->count(),
                    'weeks' => $c->weeks->map(fn ($w) => $this->week($w, $c, $lessons, $me, $enrolled)),
                    // Fellow students are not listed to each other.
                    'students' => $teaches ? $c->students->sortBy('name')->values()->map(fn ($s) => $s->only(['id', 'name']) + ['graduated_on' => $c->isJourney() ? $s->completed_on : $graduated[$s->id] ?? null, 'weeks' => $done[$s->id] ?? [], 'passed' => $c->testResults->firstWhere('user_id', $s->id)?->passed_at !== null, 'certificate' => $this->certificate($c, $s)]) : [],
                ];
            }),
        ];
    }

    /** Where the test of the class stands, which must be passed to graduate: for a student whether it can be taken and how it went, for an administrator how many passed. */
    private function test(StudyClass $c, User $me, bool $enrolled, int $taken, bool $manage): ?array
    {
        $t = app(\App\Services\ClassTest::class);
        $mine = $c->testResults->firstWhere('user_id', $me->id);

        $pre = $c->preTests->firstWhere('user_id', $me->id);
        $pre = ['open' => $open = $t->preOpen($c), 'day' => ! $open && $c->pre_open === null ? $c->preTestDay() : null, 'percent' => $pre?->taken_at ? $pre->percent : null, 'now' => $enrolled && $c->is_open && $open && ! $pre?->taken_at && $taken <= $t::PRE_UNTIL && ! $mine?->tries && $t->size($c) > 0]
            + ($manage ? ['n' => $c->preTests->whereNotNull('taken_at')->count()] : []);

        return ['pre' => $pre, 'first' => $mine?->first, 'open' => (bool) $c->test_open, 'waits' => ! $c->test_open && $manage && $c->isFinishing(), 'n' => $t->size($c), 'pass' => $t::pass(), 'now' => $enrolled && $t->isReady($c, $taken), 'best' => $mine?->best, 'passed' => $mine?->passed_at !== null, 'tries' => $mine->tries ?? 0]
            + ($manage ? ['passed_n' => $c->testResults->whereNotNull('passed_at')->count(), 'taken_n' => $c->testResults->where('tries', '>', 0)->count()] : []);
    }

    private function certificate(StudyClass $c, User $student): ?array { return ($c->isJourney() ? $student->certificate : $student->classCertificates->firstWhere('study_class_id', $c->id))?->present(); }

    /** What this person may see of one week. The inside of a week that is not active goes only to those who teach it. */
    private function week(ClassWeek $w, StudyClass $c, Collection $lessons, User $me, bool $enrolled): array
    {
        $teach = $w->taughtBy($me);
        $row = ['week' => $w->week] + $w->words($lessons) + $w->pictures() + [
            'held_on' => $w->held_on, 'teacher' => $w->teacher?->name ?? $c->teacher?->name, 'active' => $w->isActive(), 'ended' => $w->hasEnded(), 'start_time' => $w->start_time ?? $c->start_time, 'online' => $c->is_open && ($w->meeting_url ?? $c->meeting_url) !== null, 'meeting' => Meetings::ofWeek($w, $me, $enrolled, $w->claims->contains('id', $me->id)), 'at' => $w->startsAt()->timestamp, 'until' => $w->endsAt()->timestamp, 'can_teach' => $teach];
        if ($w->isActive()) {
            $row += ['materials_count' => $w->resources->count(), 'claimed' => $w->claims->contains('id', $me->id)];
        }
        if ($teach || $enrolled) {
            // The hour plan belongs to the usual topic, so a lesson KDTC renamed inside the class has none.
            $row['agenda'] = $w->title === null && $w->title_en === null ? Agenda::of($c->guide(), $w->week, $c->length() ?? 0) : [];
        }
        if ($teach || ($w->isActive() && $enrolled)) {
            $row += ['notes' => $w->notes, 'notes_en' => $w->notes_en, 'materials' => $w->resources->map(fn (Resource $r) => $r->present())->values()];
        }

        return $teach ? $row + ['id' => $w->id, 'taught' => $w->isActive() && $w->isTaught(), 'notes_private' => $w->notes_private, 'own_link' => $w->meeting_url, 'own_time' => $w->start_time, 'teacher_id' => $w->teacher_id, 'claims' => $w->claims->pluck('id')] : $row;
    }

    public function save(Request $request, ?StudyClass $class = null)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $data = $request->validate(['name' => 'required|string|max:120', 'centre_id' => 'nullable|exists:centres,id', 'teacher_id' => 'nullable|exists:users,id', 'undated' => 'boolean', 'starts_on' => 'nullable|required_unless:undated,true|date_format:Y-m-d', 'is_open' => 'boolean', 'enrolling' => 'boolean', 'meeting_url' => Meetings::RULE, 'start_time' => 'nullable|required_with:meeting_url|date_format:H:i']);
        $data += $request->validate(['name_en' => 'nullable|string|max:120', 'about' => 'nullable|string|max:3000', 'about_en' => 'nullable|string|max:3000', 'every' => 'integer|min:1|max:60', 'lessons' => 'integer|min:1|max:60', 'minutes' => 'nullable|integer|min:15|max:720']);
        $picture = ProgrammeController::checked($more = $request->validate(['image' => 'nullable|string|max:300000', 'no_image' => 'boolean']));
        if ($data['undated'] ?? false) {
            $data['starts_on'] = StudyClass::LATER;
        }
        unset($data['undated']);
        $before = $class?->teacher_id;
        $was = $class?->exists ? [$class->starts_on, $class->start_time, $class->isUndated()] : null;
        $class = $class?->exists ? $this->change($class, $data) : $this->start($request, $data);
        if ($class->teacher_id && $class->teacher_id !== $before) {
            Notice::send($class->teacher_id, 'You teach the class: '.$class->english(), 'Wewe ni mwalimu wa darasa: '.$class->name, 'classes', 'class_teacher');
        }
        // Those who joined are told when the first day is chosen, and when the day or the time changes.
        if ($was && ! $class->isUndated() && $class->is_open && ($was[0] !== $class->starts_on || substr((string) $was[1], 0, 5) !== substr((string) $class->start_time, 0, 5))) {
            $day = date('d/m/Y', strtotime($class->starts_on));
            [$en, $sw] = $class->start_time ? [', '.date('g:i A', strtotime($class->start_time)), ', saa '.Clock::swahili($class->start_time)] : ['', ''];
            Notice::send($class->students()->pluck('users.id'), $class->english().($was[2] ? " begins on $day$en" : ": the schedule has changed. It begins on $day$en"), $class->name.($was[2] ? " linaanza tarehe $day$sw" : ": ratiba imebadilika. Linaanza tarehe $day$sw"), 'classes', 'class_week');
        }
        if ($class->wasChanged('is_open')) {
            $this->clock->graduate($class);
        }
        ProgrammeController::keep($class, 'class', $picture, $more['no_image'] ?? false);

        return $this->done(__('Saved'));
    }

    /** What a class can be made from: the areas of training on the About page, and the special programmes that are still to come. */
    public function sources(Request $request)
    {
        abort_unless($request->user()->managesClasses(), 403);

        return [
            'ready' => collect(config('series.classes'))->map(fn ($x, $key) => ['ready' => $key, 'name_sw' => $x['name'], 'name_en' => $x['name_en'], 'about_sw' => $x['about'], 'about_en' => $x['about_en'], 'lessons' => count($x['lessons']), 'lengths' => Agenda::lengths($key)])->values(),
            'training' => collect(Setting::read('info', config('info'))['training'] ?? [])->map(fn ($x) => ['name_sw' => $x['name']['sw'], 'name_en' => $x['name']['en'], 'about_sw' => $x['text']['sw'], 'about_en' => $x['text']['en']])->values(),
            'programmes' => Activity::upcoming()->with('studyClass:id,name,is_open')->whereNull('weekly_session_id')->orderBy('starts_on')->limit(60)->get()
                ->map(fn (Activity $a) => ['id' => $a->id, 'name_sw' => $a->title_sw, 'name_en' => $a->title_en, 'about_sw' => $a->details_sw, 'about_en' => $a->details_en ?? $a->details_sw] + $a->only(['starts_on', 'ends_on', 'month_only', 'start_time', 'meeting_url'])
                    + ['journey' => (bool) preg_match('/kugundua kusudi|purpose discovery/i', "$a->title_sw $a->details_sw $a->details_en"), 'class' => $a->studyClass?->is_open ? $a->studyClass->name : null]),
        ];
    }

    /** A new class. One made from a special programme is linked to it, so "Read more" leads visitors here. */
    private function start(Request $request, array $data): StudyClass
    {
        $more = $request->validate(['kind' => 'nullable|in:journey,training,programme', 'ready' => ['nullable', Rule::in(array_keys(config('series.classes')))], 'activity_id' => 'nullable|required_if:kind,programme|integer|exists:activities,id', 'topics' => 'nullable|array|max:60', 'topics.*' => 'nullable|string|max:160']);
        $kind = $more['kind'] ?? 'journey';
        if ($kind === 'journey') {
            unset($data['lessons'], $data['every']);
        } elseif (! isset($data['lessons'])) {
            $this->refuse('lessons', __('Write how many lessons this class has.'));
        }

        return DB::transaction(function () use ($data, $more, $kind) {
            $class = StudyClass::create($data + ['kind' => $kind, 'ready' => $kind === 'training' ? $more['ready'] ?? null : null]);
            if ($kind !== 'journey') {
                foreach ($class->weeks as $w) {
                    $w->update(['title' => trim($more['topics'][$w->week - 1] ?? '') ?: null]);
                }
            }
            if ($id = $more['activity_id'] ?? null) {
                Activity::whereKey($id)->whereNull('weekly_session_id')->first()?->update(['study_class_id' => $class->id]);
            }
            AuditEntry::record('Started a class', $class->name);

            return $class;
        });
    }

    /** The journey always has ten weeks. Another class may get more lessons, or lose the last ones that have not been held. */
    private function change(StudyClass $class, array $data): StudyClass
    {
        if ($class->isJourney()) {
            unset($data['lessons'], $data['every']);
        }
        $extra = $class->weeks()->where('week', '>', $data['lessons'] ?? $class->lessons);
        if ((clone $extra)->where(fn ($q) => $q->whereNotNull('activated_at')->orWhereNotNull('ended_at')->orWhere('held_on', '<', now()->toDateString())->orWhereHas('resources')->orWhereNotNull('notes')->orWhereNotNull('notes_en'))->exists()) {
            $this->refuse('lessons', __('Some of the last lessons were already held or have notes. They cannot be taken away.'));
        }
        DB::transaction(function () use ($class, $data, $extra) {
            $class->update($data);
            $extra->reorder()->delete();
            $class->plan();
        });

        return $class;
    }

    public function students(Request $request, StudyClass $class)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $ids = User::active()->whereIn('id', $request->validate(['ids' => 'present|array|max:2000', 'ids.*' => 'integer'])['ids'])->pluck('id');
        $changes = $class->students()->sync($ids);
        Notice::send($changes['attached'], 'You joined the class: '.$class->english(), 'Umeongezwa kwenye darasa: '.$class->name, 'classes', 'class_joined');

        return $this->done(__('Saved'));
    }

    /** A member joins or leaves by themselves. */
    public function enrol(Request $request, StudyClass $class)
    {
        $me = $request->user();
        if ($request->validate(['in' => 'required|boolean'])['in']) {
            abort_unless($class->is_open && $class->enrolling, 409, __('This class is not taking new students.'));
            if ($class->students()->syncWithoutDetaching([$me->id])['attached']) {
                Notice::send([$class->teacher_id], $me->name.' joined the class: '.$class->english(), $me->name.' amejiunga na darasa: '.$class->name, 'classes', 'class_joined');
            }

            return $this->done(__('You have joined the class. Your name is on the attendance list.'));
        }
        $class->students()->detach($me->id);

        return $this->done(__('You have left the class'));
    }

    /** Topic, teacher, day, notes and library materials of one week. */
    public function saveWeek(Request $request, StudyClass $class, int $week)
    {
        $row = $class->weeks()->where('week', $week)->firstOrFail();
        abort_unless($request->user()->managesClasses(), 403);
        $data = $request->validate(['notes' => 'nullable|string|max:10000', 'notes_en' => 'nullable|string|max:10000', 'notes_private' => 'boolean', 'resources' => 'array|max:60', 'resources.*' => ['integer', Rule::exists('resources', 'id')->where('for_class', false)], 'meeting_url' => Meetings::RULE, 'start_time' => 'nullable|date_format:H:i']);
        $changes = ['notes' => $data['notes'] ?? null] + array_intersect_key($data, ['notes_en' => 1, 'meeting_url' => 1, 'start_time' => 1, 'notes_private' => 1]);
        if (filled($data['meeting_url'] ?? null) && blank($data['start_time'] ?? null) && ! $class->start_time) {
            $this->refuse('start_time', __('Set the time the meeting begins.'));
        }
        $plan = $request->validate(['title' => 'nullable|string|max:160', 'title_en' => 'nullable|string|max:160', 'verse' => 'nullable|string|max:120', 'about' => 'nullable|string|max:600', 'about_en' => 'nullable|string|max:600', 'teacher_id' => 'nullable|exists:users,id', 'held_on' => 'required|date_format:Y-m-d']);
        $lesson = $row->setRelation('studyClass', $class)->usual(Lesson::where('week', $week)->get()->keyBy('week'));
        $usual = ['', ...$class->part($week), $lesson['title_sw'], $lesson['title_en']];
        $mine = fn (string $key) => in_array($text = trim((string) ($plan[$key] ?? '')), ['', $lesson[$key]], true) ? null : $text;
        $own = fn (?string $title) => in_array(trim((string) $title), $usual, true) ? null : trim($title);
        $changes += ['held_on' => $plan['held_on'], 'teacher_id' => $plan['teacher_id'] ?? null,
            // The usual words are not copied, so they keep both languages.
            'title' => $own($plan['title'] ?? null), 'title_en' => $own($plan['title_en'] ?? null), 'verse' => $mine('verse'), 'about' => $mine('about'), 'about_en' => $mine('about_en')];
        $before = $row->teacher_id;
        $row->update($changes);
        if ($row->teacher_id && $row->teacher_id !== $before) {
            Notice::send($row->teacher_id, 'You will teach '.lcfirst($class->part($week)[0]).' of '.$class->english().' on '.date('d/m/Y', strtotime($row->held_on)), 'Utafundisha '.lcfirst($class->part($week)[1]).' ya '.$class->name.', tarehe '.date('d/m/Y', strtotime($row->held_on)), 'classes', 'class_teacher');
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
        abort_unless($request->user()->managesClasses(), 403);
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

    /** All the ready posters of a class in one language, with the topic in the name of each file. */
    public function posters(Request $request, StudyClass $class, string $lang)
    {
        abort_unless($class->weeks->contains(fn ($w) => $w->setRelation('studyClass', $class)->taughtBy($request->user())), 403);
        $lessons = Lesson::get()->keyBy('week');
        $clean = fn (string $x) => trim(preg_replace('/[^\p{L}\p{N} ]/u', '', $x));
        $files = $class->series() ? ['0 '.$clean($lang === 'en' ? $class->english() : $class->name) => "weeks/{$class->ready}/large/$lang-0.jpg"] : [];
        foreach ($class->weeks as $w) {
            if ($large = $w->pictures()['large']) {
                $files["{$w->week} ".$clean($w->words($lessons)["title_$lang"])] = ltrim($large, '/')."/$lang-{$w->week}.jpg";
            }
        }
        abort_unless($files, 404);
        $zip = new \ZipArchive;
        $zip->open($path = tempnam(sys_get_temp_dir(), 'posters'), \ZipArchive::OVERWRITE);
        foreach ($files as $name => $file) {
            $zip->addFile(public_path($file), "KDTC $name.jpg");
        }
        $zip->close();

        return response()->download($path, 'KDTC '.$clean($lang === 'en' ? $class->english() : $class->name).'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** An administrator opens a week to the students, or closes it again. */
    public function activate(Request $request, StudyClass $class, int $week)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $row = $class->weeks()->where('week', $week)->firstOrFail();
        $active = $request->validate(['active' => 'required|boolean'])['active'];
        if ($active === $row->isActive()) {
            return $this->done();
        }
        if ($active) {
            $this->clock->open($row, $request->user());
        } else {
            // Closed before its day, it was only opened by mistake and is still to come.
            $row->update(['activated_at' => null, 'activated_by' => null, 'ended_at' => $row->startsAt()->lessThanOrEqualTo(now()) ? now() : null]);
        }
        AuditEntry::record($active ? 'Opened class week' : 'Closed class week', $class->name.', '.$week);

        if (! $class->isJourney()) {
            return $this->done($active ? __('Lesson :n is open to the students', ['n' => $week]) : ($row->hasEnded() ? __('Lesson :n has ended', ['n' => $week]) : __('Lesson :n is closed again', ['n' => $week])));
        }

        return $this->done($active ? __('Week :n is open to the students', ['n' => $week]) : ($row->hasEnded() ? __('Week :n has ended', ['n' => $week]) : __('Week :n is closed again', ['n' => $week])));
    }

    /** A student says they took this class. The office confirms it. */
    public function claim(Request $request, StudyClass $class, int $week)
    {
        $me = $request->user();
        $row = $class->weeks()->where('week', $week)->firstOrFail();
        abort_unless($row->isActive() && $class->students()->whereKey($me->id)->exists(), 403);
        $request->validate(['done' => 'required|boolean'])['done'] ? $row->claims()->syncWithoutDetaching([$me->id => ['created_at' => now()]]) : $row->claims()->detach($me->id);

        return $this->done(__('Saved'));
    }

    /** Who took one week. */
    public function mark(Request $request, StudyClass $class)
    {
        $data = $request->validate(['week' => 'required|integer|min:1|max:60', 'ids' => 'present|array', 'ids.*' => 'integer']);
        $row = $class->weeks()->where('week', $data['week'])->firstOrFail();
        abort_unless($request->user()->managesClasses(), 403);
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
        abort_unless($request->user()->managesClasses(), 403);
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
}
