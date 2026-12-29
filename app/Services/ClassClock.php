<?php

namespace App\Services;

use App\Models\AuditEntry;
use App\Models\ClassWeek;
use App\Models\Lesson;
use App\Models\Notice;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Classes follow the date and the time. A week opens by itself when its moment comes, and a class ends the day after its last week.
 * There is no timer on the server: the first request of each minute does the work, whoever sends it.
 */
class ClassClock
{
    public function __construct(private ClassProgress $progress) {}

    public function tick(): void
    {
        if (! Cache::add('class-clock-'.now()->format('YmdHi'), true, 120)) {
            return;
        }
        // Once a day there is more to do, after the answer was sent (Daily).
        app()->runningUnitTests() || app()->terminating(fn () => app(Daily::class)->run());
        app()->runningUnitTests() || app()->terminating(function () {
            rescue(fn () => app(Chat::class)->remind());
            app(Emails::class)->flush();   // this one was made after the others had gone
        });
        $today = now()->toDateString();
        foreach (ClassWeek::with('studyClass')->whereNull('activated_at')->whereNull('ended_at')->where('held_on', '<=', $today)->whereHas('studyClass', fn ($q) => $q->where('is_open', true))->orderBy('held_on')->get() as $week) {
            if ($week->startsAt()->lessThanOrEqualTo(now())) {
                $this->open($week, null);
            }
        }
        $over = StudyClass::where('is_open', true)->whereNull('clock_closed_at')->whereDoesntHave('weeks', fn ($q) => $q->where('held_on', '>=', $today))->get();
        foreach ($over as $class) {
            if (StudyClass::whereKey($class->id)->where('is_open', true)->whereNull('clock_closed_at')->update(['is_open' => false, 'clock_closed_at' => now()])) {
                AuditEntry::create(['action' => 'Class ended by the calendar', 'subject' => $class->name]);
                $this->graduate($class);
            }
        }
    }

    /** Opens a week and tells the students. $by is null when the clock did it. */
    public function open(ClassWeek $week, ?User $by): void
    {
        // Two people may arrive in the same second; only one of them opens it.
        if (! ClassWeek::whereKey($week->id)->whereNull('activated_at')->update(['activated_at' => now(), 'activated_by' => $by?->id, 'ended_at' => null, 'updated_at' => now()])) {
            return;
        }
        $week->refresh();
        $class = $week->studyClass;
        $words = $week->words(Lesson::where('week', $week->week)->get()->keyBy('week'));
        [$en, $sw] = $class->part($week->week);
        $about = fn ($part, $title, $name) => $part === $title ? $name : $title;
        $live = $week->start_time ?? $class->start_time ? $week->phase() === 'live' : false;
        Notice::send($class->students()->pluck('users.id'), ($live ? 'The class is on now, '.lcfirst($en).': ' : "$en is open: ").$about($en, $words['title_en'], $class->english()), ($live ? 'Darasa linaendelea sasa, '.lcfirst($sw).': ' : $sw.($class->isJourney() ? ' imefunguliwa: ' : ' limefunguliwa: ')).$about($sw, $words['title_sw'], $class->name), 'classes', 'class_week', $by === null);
        if ($week->week === $class->lessons) {
            // Nobody graduates without the test, so an administrator hears when it is still closed.
            $class->test_open ? app(ClassTest::class)->tell($class) : Notice::send(User::office(null), 'The last lesson of '.$class->english().' has come and its test is not open. Open it, so that students can graduate.', 'Somo la mwisho la '.$class->name.' limefika na jaribio lake halijafunguliwa. Lifungue ili wanafunzi waweze kuhitimu.', 'classes', 'class_test', self: true);
            $this->graduate($class);
        }
    }

    /** When the last week opens or the class ends, those with enough classes graduate. */
    public function graduate(StudyClass $class): void
    {
        if (! $class->isJourney()) {
            $class->students()->get()->each(fn ($s) => $this->progress->settle($class, $s));

            return;
        }
        $class->students()->get()->each(fn ($s) => $this->progress->update($s, $s->weeks_completed));
    }
}
