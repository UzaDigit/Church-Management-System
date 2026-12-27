<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Department;
use App\Models\WeeklySession;
use Illuminate\Support\Facades\Cache;

/** Turns the weekly sessions into dated activities for the next twelve months, so the calendar is already filled. */
class WeeklySchedule
{
    public function ensure(): void
    {
        if (! Cache::add('calendar-schedule-'.now()->toDateString(), true, now()->endOfDay())) {
            return;
        }

        $this->fill(0, 371);
    }

    public function fill(int $fromDay, int $toDay): void
    {
        $departmentId = Department::where('kind', 'programmes')->value('id');
        $rows = [];

        foreach (WeeklySession::all() as $session) {
            for ($i = $fromDay; $i < $toDay; $i++) {
                $day = now()->addDays($i);
                if ($day->dayOfWeek === $session->weekday) {
                    $rows[] = [
                        'weekly_session_id' => $session->id, 'starts_on' => $day->toDateString(), 'start_time' => $session->start_time,
                        'title_sw' => $session->title_sw, 'title_en' => $session->title_en,
                        'details_sw' => $session->place_sw, 'details_en' => $session->place_en,
                        'department_id' => $departmentId, 'created_at' => now(), 'updated_at' => now(),
                    ];
                }
            }
        }

        if ($rows) {
            Activity::insertOrIgnore($rows);
        }
    }

    public function changeTime(WeeklySession $session, string $time): void
    {
        $session->update(['start_time' => $time]);
        $session->activities()->where('starts_on', '>=', now()->toDateString())->update(['start_time' => $time]);
    }
}
