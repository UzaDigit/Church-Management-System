<?php

namespace App\Services;

use App\Models\Notice;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Records who took which class, and tells a member who has just graduated. */
class ClassProgress
{
    public function mark(StudyClass $class, int $week, User $student, bool $took): void
    {
        if (! $class->isJourney()) {
            $id = $class->weeks()->where('week', $week)->value('id');
            $took ? DB::table('class_attendance')->insertOrIgnore(['class_week_id' => $id, 'user_id' => $student->id, 'created_at' => now()]) : DB::table('class_attendance')->where(['class_week_id' => $id, 'user_id' => $student->id])->delete();
            $this->settle($class, $student);

            return;
        }
        DB::transaction(function () use ($class, $week, $student, $took) {
            $rows = fn () => DB::table('lesson_progress')->where('user_id', $student->id);
            $before = $rows()->count();
            $took ? DB::table('lesson_progress')->insertOrIgnore(['user_id' => $student->id, 'week' => $week, 'study_class_id' => $class->id, 'created_at' => now(), 'updated_at' => now()])
                : $rows()->where('week', $week)->delete();
            $was = $student->weeks_completed;
            $count = $rows()->count();
            // Weeks an administrator entered by hand before the class are kept.
            $this->update($student, $was > $before ? max($was, $count) : $count);
        });
    }

    /** Whether this student has graduated from a class that is not the journey: enough lessons, and the test passed. The rule is the one of User::setWeeks. */
    public function settle(StudyClass $class, User $student): void
    {
        $took = DB::table('class_attendance')->join('class_weeks', 'class_weeks.id', '=', 'class_week_id')->where('study_class_id', $class->id)->where('user_id', $student->id)->count();
        $row = DB::table('class_graduates')->where(['study_class_id' => $class->id, 'user_id' => $student->id]);
        if ($took < $class->needed()) {
            // Taken away only by a correction to fewer lessons than one graduated with, not by a rule that asks for more later.
            if ($took < (int) (clone $row)->value('lessons')) {
                $row->delete();
                app(Certificates::class)->award($student, $class, null);
            }

            return;
        }
        if ((clone $row)->exists() || ! ClassTest::passed($student, $class)) {
            return;
        }
        if ($took >= $class->lessons || $class->isFinishing()) {
            DB::table('class_graduates')->insertOrIgnore(['study_class_id' => $class->id, 'user_id' => $student->id, 'lessons' => $class->needed(), 'graduated_on' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            app(Certificates::class)->award($student, $class, now()->toDateString());
            Notice::send($student->id, 'Congratulations, you have graduated from the class: '.$class->english().'. Your certificate is ready.', 'Hongera, umehitimu darasa: '.$class->name.'. Cheti chako kiko tayari.', 'classes', 'graduate', true);
            Notice::send(User::office(null), $student->name.' has graduated from the class: '.$class->english().'. The certificate is ready to send.', $student->name.' amehitimu darasa: '.$class->name.'. Cheti kiko tayari kutumwa.', 'certificates', 'graduate');
        }
    }

    /** Which weeks each of these people took: [user => [weeks]]. The weeks of the journey count wherever they were taken. */
    public static function taken(StudyClass $class, iterable $users): array
    {
        $rows = $class->isJourney() ? DB::table('lesson_progress') : DB::table('class_attendance')->join('class_weeks', 'class_weeks.id', '=', 'class_week_id')->where('study_class_id', $class->id);

        return $rows->whereIn('user_id', $users)->orderBy('week')->get(['user_id', 'week'])->groupBy('user_id')->map(fn ($r) => $r->pluck('week')->all())->all();
    }

    /** Marks of every kind of class, one row for each person and lesson: study_class_id, week, user_id, created_at. */
    public static function marks()
    {
        return DB::query()->fromSub(DB::table('lesson_progress')->whereNotNull('study_class_id')->select('study_class_id', 'week', 'user_id', 'created_at')
            ->unionAll(DB::table('class_attendance')->join('class_weeks', 'class_weeks.id', '=', 'class_week_id')->select('study_class_id', 'week', 'user_id', 'class_attendance.created_at')), 'marks');
    }

    public function update(User $student, int $weeks): void
    {
        $was = $student->completed_on;
        $student->setWeeks($weeks);
        if (! $was && $student->completed_on) {
            Notice::send($student->id, 'Congratulations, you have graduated. Your certificate is ready.', 'Hongera, umehitimu. Cheti chako kiko tayari.', 'classes', 'graduate', true);
            Notice::send(User::office(null), $student->name.' has graduated. The certificate is ready to send.', $student->name.' amehitimu. Cheti kiko tayari kutumwa.', 'certificates', 'graduate');
        }
    }
}
