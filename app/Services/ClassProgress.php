<?php

namespace App\Services;

use App\Models\Notice;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Records who took which of the ten classes, and tells a member who has just graduated. */
class ClassProgress
{
    public function mark(StudyClass $class, int $week, User $student, bool $took): void
    {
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
