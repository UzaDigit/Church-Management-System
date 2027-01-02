<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Department;
use App\Models\WeeklySession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Turns the weekly sessions into dated activities for the next twelve months, so the calendar is already filled. */
class WeeklySchedule
{
    public function ensure(): void
    {
        if (! Cache::add('calendar-schedule-'.now()->toDateString(), true, now()->endOfDay())) {
            return;
        }

        $this->fill(0, 371);
        Topics::refresh();
    }

    public function fill(int $fromDay, int $toDay): void
    {
        $departmentId = Department::where('kind', 'programmes')->value('id');
        $rows = [];

        foreach (WeeklySession::running()->get() as $session) {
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
            Topics::$stale = true;
        }
    }

    /** A new session goes on the calendar at once. */
    public function add(array $data): WeeklySession
    {
        $session = WeeklySession::create($data);
        $this->fill(0, 371);

        return $session;
    }

    /** Changes the days still to come. A day that was given its own title, place or time keeps it, and the past stays as it was. */
    public function change(WeeklySession $session, array $data): void
    {
        DB::transaction(function () use ($session, $data) {
            $old = $session->only(['weekday', 'start_time', 'title_sw', 'title_en', 'place_sw', 'place_en']);
            $session->update($data);
            $coming = fn () => $session->activities()->where('starts_on', '>=', now()->toDateString());
            foreach (['start_time' => 'start_time', 'title_sw' => 'title_sw', 'title_en' => 'title_en', 'place_sw' => 'details_sw', 'place_en' => 'details_en'] as $from => $to) {
                if ($old[$from] !== $session->$from) {
                    $coming()->where($to, $old[$from])->update([$to => $session->$from]);
                }
            }
            if ($old['weekday'] !== $session->weekday) {
                // Moved, not made again, so those who said they will come stay on the list. Today's own is left alone.
                $days = ($session->weekday - $old['weekday'] + 7) % 7;
                $coming()->where('starts_on', '>', now()->toDateString())->orderByDesc('starts_on')->get()->each(fn (Activity $a) => $a->update(['starts_on' => Carbon::parse($a->starts_on)->addDays($days)->toDateString()]));
                $this->fill(0, 371);
            }
        });
    }

    /** Off for now: its days to come leave the calendar, with the names and duties on them, and wait. */
    public function pause(WeeklySession $session): void
    {
        DB::transaction(function () use ($session) {
            $session->activities()->where('starts_on', '>=', now()->toDateString())->where('cancelled', false)->whereDoesntHave('people', fn ($q) => $q->where('activity_user.attended', true))->update(['cancelled' => true, 'paused' => true]);
            Topics::$stale = true;
            $session->update(['is_open' => false]);
        });
    }

    /** On again: the same days come back. A day that was taken off by hand stays off. */
    public function resume(WeeklySession $session): void
    {
        DB::transaction(function () use ($session) {
            $session->activities()->where('paused', true)->where('starts_on', '>=', now()->toDateString())->update(['cancelled' => false]);
            $session->activities()->where('paused', true)->update(['paused' => false]);
            $session->update(['is_open' => true, 'removed' => false]);
            $this->fill(0, 371);
        });
    }

    /** Takes the days to come off the calendar. Past days and their attendance stay for the reports. */
    public function end(WeeklySession $session): void
    {
        DB::transaction(function () use ($session) {
            $session->activities()->where('starts_on', '>=', now()->toDateString())->whereDoesntHave('people', fn ($q) => $q->where('activity_user.attended', true))->delete();
            Topics::$stale = true;
            $session->activities()->exists() ? $session->update(['is_open' => false, 'removed' => true]) : $session->delete();
        });
    }
}
