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

    public function test_a_weekly_event_is_switched_off_and_on_and_deleted(): void
    {
        $make = fn ($role, $phone) => User::create(['name' => $role, 'phone' => $phone, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
        [$admin, $asha] = [$make('admin', '+255711000222'), $make('member', '+255711000223')];
        $s = WeeklySession::running()->first();
        WeeklySession::where('id', '!=', $s->id)->delete();
        app(\App\Services\WeeklySchedule::class)->fill(0, 371);
        [$first, $second] = $s->activities()->orderBy('starts_on')->limit(2)->get();
        $first->update(['cancelled' => true]);   // taken off by hand
        $second->people()->attach($asha->id, ['going' => true]);
        $url = "/api/weekly/{$s->id}/switch";
        $on = fn () => $s->activities()->where('cancelled', false)->count();
        $days = $on();

        $this->actingAs($asha)->postJson($url, ['on' => false])->assertForbidden();
        $this->actingAs($admin)->postJson($url, ['on' => false])->assertOk()->assertJsonPath('state.weekly.0.is_open', false);
        $this->postJson($url, ['on' => false])->assertStatus(409);
        $this->assertSame(0, $on());
        $this->assertSame([], $this->week()['rows']);
        app(\App\Services\WeeklySchedule::class)->fill(0, 371);
        $this->assertSame(0, $on());

        $this->postJson($url, ['on' => true])->assertOk()->assertJsonPath('state.weekly.0.is_open', true);
        $this->assertSame([$days, true, false, 1], [$on(), $first->fresh()->cancelled, $second->fresh()->cancelled, $second->people()->count()]);

        // Deleted while it is off.
        $this->postJson($url, ['on' => false])->assertOk();
        $this->deleteJson("/api/weekly/{$s->id}")->assertOk()->assertJsonPath('state.weekly', []);
        $this->assertSame([0, null], [Activity::where('starts_on', '>=', '2027-03-10')->count(), $s->fresh()]);
    }

    public function test_an_event_has_a_picture_for_each_language(): void
    {
        $admin = User::create(['name' => 'Admin', 'phone' => '+255711000333', 'password' => 'secret-123', 'role' => 'admin', 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
        $s = WeeklySession::running()->first();
        $this->event('Shukrani', '2027-03-14', ['weekly_session_id' => $s->id]);
        $jpeg = function (int $w) { $i = imagecreatetruecolor($w, 9); ob_start(); imagejpeg($i); return 'data:image/jpeg;base64,'.base64_encode(ob_get_clean()); };
        $form = $s->only(['weekday', 'start_time', 'title_sw', 'title_en', 'place_sw', 'place_en']);
        $seen = fn () => collect($this->getJson('/api/public/programmes')->json('week.rows'))->firstWhere('title_sw', 'Shukrani');
        $wide = fn ($url) => getimagesizefromstring($this->get($url)->assertOk()->getContent())[0];

        // Only the English one: everyone sees it.
        $this->actingAs($admin)->putJson("/api/weekly/{$s->id}", $form + ['image_en' => $jpeg(32)])->assertOk();
        $this->assertSame([$seen()['picture_en'], null], [$seen()['picture'], $seen()['picture_sw']]);
        $this->putJson("/api/weekly/{$s->id}", $form + ['image' => $jpeg(16)])->assertOk();
        $this->assertSame([16, 32], [$wide($seen()['picture']), $wide($seen()['picture_en'])]);
        $this->putJson("/api/programmes/weekly/{$s->id}", ['no_image_en' => true])->assertOk();
        $this->assertSame([16, null], [$wide($seen()['picture']), $seen()['picture_en']]);
        $this->putJson("/api/weekly/{$s->id}", $form + ['image_en' => 'data:image/png;base64,AAAA'])->assertJsonValidationErrors('image_en');
    }

    public function test_thursday_repeats_the_topic_of_sunday_unless_it_has_its_own(): void
    {
        $admin = User::create(['name' => 'Admin', 'phone' => '+255711000444', 'password' => 'secret-123', 'role' => 'admin', 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
        WeeklySession::query()->delete();
        $form = fn ($day, $sw, $en, $more = []) => $more + ['weekday' => $day, 'start_time' => '16:00', 'title_sw' => $sw, 'title_en' => $en, 'place_sw' => 'Kituoni', 'about_sw' => "Kuhusu $sw"];
        $this->actingAs($admin)->postJson('/api/weekly', $form(4, 'Mtandaoni', 'Online', ['topic_from' => 4]))->assertJsonValidationErrors('topic_from');
        $this->postJson('/api/weekly', $form(4, 'Mtandaoni', 'Online', ['topic_from' => 0, 'meeting_url' => 'https://meet.example.org/abc']))->assertOk();
        $thursday = WeeklySession::first();
        $on = fn ($day) => $thursday->activities()->where('starts_on', $day)->first();
        $this->assertSame('Mtandaoni', $on('2027-03-18')->title_sw);

        // Sunday 14 March: a topic is put on the calendar, and the Thursday after it follows. The Thursday before does not.
        $this->postJson('/api/weekly', $form(0, 'Nguvu ya Shukrani', 'The Power of Thanksgiving'))->assertOk();
        $sunday = WeeklySession::where('weekday', 0)->first();
        $this->assertSame(['Mtandaoni', 'Nguvu ya Shukrani', 'The Power of Thanksgiving'], [$on('2027-03-11')->title_sw, $on('2027-03-18')->title_sw, $on('2027-03-18')->title_en]);
        $a = $on('2027-03-18');
        $send = ['title' => $a->title_sw, 'starts_on' => $a->starts_on, 'start_time' => '20:30', 'department_id' => $a->department_id];

        // A lesson on the same Sunday may be chosen instead.
        $class = StudyClass::create(['name' => 'Kerygma', 'kind' => 'training', 'starts_on' => '2027-03-14', 'lessons' => 2, 'start_time' => '09:00']);
        $lesson = $class->weeks()->orderBy('week')->first();
        $this->putJson("/api/activities/$a->id", ['topic_of' => "class-$lesson->id"] + $send)->assertOk();
        $this->assertSame('Kerygma, Somo la 1', $on('2027-03-18')->title_sw);

        // A topic of its own, in two languages; then back.
        $this->putJson("/api/activities/$a->id", ['topic_of' => 'own', 'title' => 'Imani', 'title_en' => 'Faith'] + $send)->assertOk();
        $this->putJson("/api/weekly/$sunday->id", $form(0, 'Upendo', 'Love'))->assertOk();
        $this->assertSame(['Imani', 'Faith', 'Upendo'], [$on('2027-03-18')->title_sw, $on('2027-03-18')->title_en, $on('2027-03-25')->title_sw]);
        $this->putJson("/api/activities/$a->id", ['topic_of' => null] + $send)->assertOk();
        $this->assertSame('Upendo', $on('2027-03-18')->title_sw);

        // Visitors see the topic with its words, and which event it is.
        Carbon::setTestNow('2027-03-16 09:00:00');
        $card = collect($this->week()['rows'])->firstWhere('starts_on', '2027-03-18');
        $this->assertSame(['Upendo', 'Mtandaoni', 'Kuhusu Upendo', true], [$card['title_sw'], $card['of_sw'], $card['about_sw'], $card['online']]);

        // Sunday goes: Thursday is called by its own name again. So it is when the rule is taken off.
        $this->postJson("/api/weekly/$sunday->id/switch", ['on' => false])->assertOk();
        $this->assertSame('Mtandaoni', $on('2027-04-08')->title_sw);
        $this->postJson("/api/weekly/$sunday->id/switch", ['on' => true])->assertOk();
        $this->assertSame('Upendo', $on('2027-04-08')->title_sw);
        $this->putJson("/api/weekly/$thursday->id", $form(4, 'Mtandaoni', 'Online', ['topic_from' => null]))->assertOk();
        $this->assertSame('Mtandaoni', $on('2027-04-08')->title_sw);
    }
}
