<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\Notice;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Classes that walk through the ten weeks of Safari ya Kugundua Kusudi. */
class ClassController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user();
        $manage = $me->managesClasses();
        $classes = StudyClass::with(['teacher:id,name', 'students:id,name,weeks_completed,completed_on'])->orderByDesc('is_open')->orderByDesc('starts_on')
            ->when(! $manage, fn ($q) => $q->where(fn ($q) => $q->where('teacher_id', $me->id)->orWhereHas('students', fn ($s) => $s->whereKey($me->id))))->get();
        $done = DB::table('lesson_progress')->whereIn('user_id', $classes->flatMap->students->pluck('id')->push($me->id)->unique())->get(['user_id', 'week'])->groupBy('user_id')->map->pluck('week');

        return [
            'lessons' => Lesson::inOrder()->get(['week', 'title_sw', 'title_en', 'verse']),
            'my_weeks' => $done[$me->id] ?? [],
            'classes' => $classes->map(function (StudyClass $c) use ($me, $manage, $done) {
                $teach = $manage || $c->teacher_id === $me->id;

                return $c->only(['id', 'name', 'centre_id', 'teacher_id', 'starts_on', 'is_open']) + [
                    'teacher' => $c->teacher?->name, 'can_teach' => $teach, 'count' => $c->students->count(),
                    // Fellow students are not listed to each other.
                    'students' => $teach ? $c->students->sortBy('name')->values()->map(fn ($s) => $s->only(['id', 'name', 'weeks_completed', 'completed_on']) + ['weeks' => $done[$s->id] ?? []]) : [],
                ];
            }),
        ];
    }

    public function save(Request $request, ?StudyClass $class = null)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $data = $request->validate(['name' => 'required|string|max:120', 'centre_id' => 'nullable|exists:centres,id', 'teacher_id' => 'nullable|exists:users,id', 'starts_on' => 'required|date_format:Y-m-d', 'is_open' => 'boolean']);
        $before = $class?->teacher_id;
        $class = $class?->exists ? tap($class)->update($data) : StudyClass::create($data);
        if ($class->teacher_id && $class->teacher_id !== $before) {
            Notice::send($class->teacher_id, 'You teach the class: '.$class->name, 'Wewe ni mwalimu wa darasa: '.$class->name, 'classes');
        }

        return $this->done(__('Saved'));
    }

    public function students(Request $request, StudyClass $class)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $ids = User::active()->whereIn('id', $request->validate(['ids' => 'present|array|max:2000', 'ids.*' => 'integer'])['ids'])->pluck('id');
        $changes = $class->students()->sync($ids);
        foreach ($changes['attached'] as $id) {
            Notice::send($id, 'You joined the class: '.$class->name, 'Umeongezwa kwenye darasa: '.$class->name, 'classes');
        }

        return $this->done(__('Saved'));
    }

    /** Marks who finished one week. */
    public function week(Request $request, StudyClass $class)
    {
        abort_unless($request->user()->managesClasses() || $class->teacher_id === $request->user()->id, 403);
        $data = $request->validate(['week' => 'required|integer|min:1|max:10', 'ids' => 'present|array', 'ids.*' => 'integer']);

        DB::transaction(function () use ($class, $data) {
            foreach ($class->students as $student) {
                $before = DB::table('lesson_progress')->where('user_id', $student->id)->count();
                $row = ['user_id' => $student->id, 'week' => $data['week']];
                in_array($student->id, $data['ids'])
                    ? DB::table('lesson_progress')->insertOrIgnore($row + ['study_class_id' => $class->id, 'created_at' => now(), 'updated_at' => now()])
                    : DB::table('lesson_progress')->where($row)->delete();
                $was = $student->weeks_completed;
                $count = DB::table('lesson_progress')->where('user_id', $student->id)->count();
                // Weeks an administrator entered by hand before the class are kept.
                $student->setWeeks($was > $before ? max($was, $count) : $count);
                if ($was < 10 && $student->weeks_completed >= 10) {
                    Notice::send($student->id, 'You completed all ten weeks. Your certificate is ready.', 'Umemaliza wiki zote kumi. Cheti chako kiko tayari.', 'classes');
                }
            }
        });

        return $this->done(__('Saved'));
    }
}
