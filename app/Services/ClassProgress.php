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
