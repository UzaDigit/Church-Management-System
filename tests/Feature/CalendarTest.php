<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ClassWeek;
use App\Models\StudyClass;
use App\Models\User;
use App\Models\WeeklySession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        // A Wednesday.
        Carbon::setTestNow('2027-03-10 09:00:00');
        Activity::query()->delete();
        StudyClass::query()->update(['is_open' => false]);
        ClassWeek::query()->delete();
    }

    private function event(string $name, string $day, array $more = []): Activity { return Activity::create($more + ['title_sw' => $name, 'title_en' => $name, 'starts_on' => $day, 'start_time' => '10:00', 'is_public' => true, 'department_id' => \App\Models\Department::value('id')]); }

    private function week(): array { return $this->getJson('/api/public/programmes')->assertOk()->json('week'); }

    private function names(): array { return array_column($this->week()['rows'], 'title_sw'); }

    public function test_this_week_is_read_from_the_calendar(): void
    {
        $session = WeeklySession::running()->first();
        $session->update(['meeting_url' => 'https://meet.example.org/secret-zq', 'about_sw' => 'Maelezo ya kipindi']);
        $this->event('Jumapili', '2027-03-14', ['weekly_session_id' => $session->id, 'is_public' => false, 'start_time' => '16:30']);
        $this->event('Wiki ijayo', '2027-03-15');
        $this->event('Jana', '2027-03-09');
        $this->event('Siku tatu', '2027-03-09', ['ends_on' => '2027-03-11']);
        $this->event('Kikao cha viongozi', '2027-03-12', ['is_public' => false]);
        $this->event('Limefutwa', '2027-03-12', ['cancelled' => true]);
        $this->event('Mwezi tu', '2027-03-01', ['month_only' => true, 'start_time' => null]);
        $class = StudyClass::create(['name' => 'Darasa la Kalenda', 'kind' => 'training', 'starts_on' => '2027-03-13', 'lessons' => 3, 'start_time' => '09:00', 'meeting_url' => 'https://meet.example.org/class-zq']);
        StudyClass::create(['name' => 'Bila tarehe', 'kind' => 'training', 'starts_on' => StudyClass::LATER, 'lessons' => 2]);

        $week = $this->week();
        $this->assertSame(['this', '2027-03-08', '2027-03-14'], [$week['when'], $week['from'], $week['to']]);
        $this->assertSame(['Siku tatu', 'Darasa la Kalenda', 'Jumapili'], array_column($week['rows'], 'title_sw'));
        $this->assertSame(['special', 'class', 'weekly'], array_column($week['rows'], 'kind'));
        $this->assertSame('Maelezo ya kipindi', $week['rows'][2]['about_sw']);
        $this->assertTrue($week['rows'][2]['online']);
        $this->assertStringNotContainsString('-zq', $this->getJson('/api/public/programmes')->getContent());

        // Moved or ended in the class: the calendar follows.
        $class->update(['starts_on' => '2027-03-20']);
        $this->assertSame(['Siku tatu', 'Jumapili'], $this->names());
    }

    public function test_when_nothing_is_left_the_next_days_are_shown_with_their_own_name(): void
    {
        $this->assertSame([], $this->week()['rows']);
        $this->event('Mbali', '2027-04-22');
        $this->assertSame(['later', '2027-04-19'], [$this->week()['when'], $this->week()['from']]);
        $this->event('Karibu', '2027-03-18');
        $this->assertSame('next', $this->week()['when']);
        $this->assertSame(['Karibu'], $this->names());
    }

    public function test_members_see_the_lessons_of_classes_on_the_calendar(): void
    {
        $class = StudyClass::create(['name' => 'Darasa la Kalenda', 'kind' => 'training', 'starts_on' => '2027-03-13', 'lessons' => 3, 'start_time' => '09:00', 'meeting_url' => 'https://meet.example.org/class-zq']);
        StudyClass::create(['name' => 'Bila tarehe', 'kind' => 'training', 'starts_on' => StudyClass::LATER, 'lessons' => 2]);
        $user = User::create(['name' => 'Asha', 'phone' => '+255711000111', 'password' => 'secret-123', 'role' => 'member', 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
        $lessons = fn () => $this->actingAs($user)->getJson('/api/state')->assertOk()->json('state.lessons');
        $this->assertSame(['2027-03-13', '2027-03-20', '2027-03-27'], array_column($lessons(), 'starts_on'));
        $this->assertSame(['Somo la 1', false], [$lessons()[0]['details_sw'], $lessons()[0]['mine']]);
        $this->assertStringNotContainsString('class-zq', json_encode($lessons()));
        $class->students()->attach($user->id);
        $this->assertTrue($lessons()[0]['mine']);
        // Ended after the first lesson: that one stays as history, the others leave.
        Carbon::setTestNow('2027-03-15 09:00:00');
        $class->update(['is_open' => false]);
        $this->assertSame(['2027-03-13'], array_column($lessons(), 'starts_on'));
    }
}
