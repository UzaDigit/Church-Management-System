<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReadyClassTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 1000;

    private function person(string $role): User { return User::create(['name' => "$role Person", 'phone' => '+25571100'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh(); }

    public function test_every_ready_lesson_has_its_words_and_posters(): void
    {
        $this->assertCount(5, config('series.classes'));
        $this->assertCount(10, config('series.journey'));
        foreach (config('series.classes') as $key => $c) {
            $this->assertCount(10, $c['lessons']);
            foreach (range(0, 10) as $n) {
                foreach (['sw', 'en'] as $l) {
                    $this->assertFileExists(public_path("weeks/$key/$l-$n.jpg"));
                    $this->assertFileExists(public_path("weeks/$key/large/$l-$n.jpg"));
                }
            }
            foreach ($c['lessons'] as $lesson) {
                $this->assertCount(6, array_filter($lesson));
                $this->assertLessThanOrEqual(600, max(mb_strlen($lesson[4]), mb_strlen($lesson[5])));
            }
        }
    }

    public function test_a_ready_class_waits_for_its_dates(): void
    {
        $admin = $this->person('admin');
        $member = $this->person('member');
        $body = ['name' => 'Baraka', 'name_en' => 'Blessing', 'kind' => 'training', 'ready' => 'baraka', 'lessons' => 10, 'every' => 7, 'enrolling' => true, 'is_open' => true];
        $this->actingAs($admin)->getJson('/api/classes/sources')->assertJsonCount(5, 'ready');
        $this->postJson('/api/classes', $body)->assertJsonValidationErrors('starts_on');
        $this->postJson('/api/classes', $body + ['undated' => true])->assertOk();
        $class = StudyClass::sole();
        $this->assertTrue($class->isUndated());

        // a visitor sees the poster, scripture and description, and nothing has opened
        $seen = $this->getJson('/api/public/classes')->assertOk()->json('classes.0');
        $this->assertSame(['/weeks/baraka/sw-0.jpg', '/weeks/baraka/en-0.jpg'], [$seen['picture'], $seen['picture_en']]);
        $this->assertSame(['Baraka ni nini?', 'What is blessing?', 'Mwanzo 1:22', 'Genesis 1:22', '/weeks/baraka/en-1.jpg', false], [$seen['weeks'][0]['title_sw'], $seen['weeks'][0]['title_en'], $seen['weeks'][0]['verse'], $seen['weeks'][0]['verse_en'], $seen['weeks'][0]['picture_en'], $seen['weeks'][0]['active']]);
        $this->assertNotEmpty($seen['weeks'][9]['about_en']);

        // changing the words of one lesson: the poster with the old topic goes away, the rest stays
        $week = ['title' => 'Mada mpya', 'title_en' => null, 'verse' => 'Mwanzo 1:22', 'about' => 'Maelezo yangu', 'about_en' => '', 'held_on' => $class->weeks[0]->held_on];
        $this->actingAs($member)->putJson("/api/classes/{$class->id}/weeks/1", $week)->assertForbidden();
        $this->actingAs($admin)->putJson("/api/classes/{$class->id}/weeks/1", $week)->assertOk();
        $row = $this->getJson('/api/classes')->json('classes.0.weeks.0');
        $this->assertSame(['Mada mpya', 'Maelezo yangu', 'Maelezo yangu', null, 'Genesis 1:22'], [$row['title_en'], $row['about'], $row['about_en'], $row['picture'], $row['verse_en']]);
        $this->putJson("/api/classes/{$class->id}/weeks/1", ['title' => 'Baraka ni nini?', 'title_en' => 'What is blessing?', 'about' => ''] + $week)->assertOk();
        $this->assertSame('/weeks/baraka/sw-1.jpg', $this->getJson('/api/classes')->json('classes.0.weeks.0.picture'));

        // all posters in one file, for those who teach
        $this->assertSame('application/zip', $this->get("/api/classes/{$class->id}/posters/en")->assertOk()->headers->get('Content-Type'));
        $this->actingAs($member)->get("/api/classes/{$class->id}/posters/en")->assertForbidden();

        // whoever joined is told once the date is chosen, and the other lessons follow
        $this->postJson("/api/classes/{$class->id}/enrol", ['in' => true])->assertOk();
        $day = now()->addDays(5)->toDateString();
        $this->actingAs($admin)->putJson("/api/classes/{$class->id}", ['starts_on' => $day, 'undated' => false, 'start_time' => '19:00'] + $body)->assertOk();
        $this->assertSame([$day, now()->addDays(68)->toDateString()], [$class->fresh()->weeks[0]->held_on, $class->fresh()->weeks[9]->held_on]);
        $this->assertTrue(Notice::where('user_id', $member->id)->where('text_sw', 'like', '%linaanza tarehe%')->exists());
    }

    public function test_the_weeks_of_the_journey_have_a_short_description(): void
    {
        $this->seed(\Database\Seeders\CoreSeeder::class);
        StudyClass::create(['name' => 'Safari', 'starts_on' => now()->addDay()->toDateString()]);
        $week = $this->getJson('/api/public/classes')->json('classes')[0]['weeks'][3];
        $this->assertSame([config('series.journey')[3][0], '/weeks/sw-4.jpg', '/weeks/large'], [$week['about'], $week['picture'], $week['large']]);
    }

    public function test_the_schedule_is_worked_out_from_the_first_day(): void
    {
        $admin = $this->person('admin');
        $member = $this->person('member');
        $this->travelTo('2027-01-04 10:00');
        $class = StudyClass::create(['name' => 'Wito', 'kind' => 'training', 'ready' => 'wito', 'starts_on' => StudyClass::LATER, 'is_open' => true]);
        $class->students()->attach($member->id);
        $plan = fn (array $more) => $this->actingAs($admin)->putJson("/api/classes/{$class->id}", $more + ['name' => 'Wito', 'lessons' => 10, 'every' => 7, 'is_open' => true, 'enrolling' => true])->assertOk();
        $days = fn () => $class->weeks()->pluck('held_on')->all();
        $told = fn () => Notice::where('user_id', $member->id)->latest('id')->value('text_sw');

        $plan(['starts_on' => '2027-01-09', 'start_time' => '16:00', 'minutes' => 210]);   // a Saturday
        $this->assertSame(['2027-01-09', '2027-01-16', '2027-03-13'], [$days()[0], $days()[1], $days()[9]]);
        $this->assertSame('Wito linaanza tarehe 09/01/2027, saa 10:00 jioni', $told());

        // the hour plan of the guide: five topics of 15 minutes, 3 hours 30 in all, or 3 hours in the short form
        $week = fn ($who) => $this->actingAs($who)->getJson('/api/classes')->json('classes.0.weeks.0');
        $this->assertSame([210, 'Agizo kuu', 15], [array_sum(array_column($week($admin)['agenda'], 'min')), $week($member)['agenda'][1]['sw'], $week($member)['agenda'][1]['min']]);
        $this->assertArrayNotHasKey('notes', $week($member));
        $this->assertArrayNotHasKey('agenda', $this->getJson('/api/public/classes')->json('classes.0.weeks.0'));
        $this->assertSame(210 * 60, $week($admin)['until'] - $week($admin)['at']);
        $plan(['starts_on' => '2027-01-09', 'start_time' => '16:00', 'minutes' => 180]);
        $this->assertSame(180, array_sum(array_column($week($admin)['agenda'], 'min')));

        // a lesson that was taught keeps its day; the others move with the new first day
        $this->travelTo('2027-01-11 10:00');
        $this->getJson('/api/public/classes');
        app(\App\Services\ClassProgress::class)->mark($class, 1, $member, true);
        $plan(['starts_on' => '2027-01-10', 'start_time' => '16:00', 'minutes' => 180]);
        $this->assertSame(['2027-01-09', '2027-01-17', '2027-03-14'], [$days()[0], $days()[1], $days()[9]]);
        $this->assertStringContainsString('ratiba imebadilika', $told());
        $plan(['undated' => true]);
        $this->assertTrue($class->fresh()->isUndated());
    }

    public function test_every_guide_adds_up(): void
    {
        foreach (['journey', ...array_keys(config('series.classes'))] as $key) {
            foreach (range(1, 10) as $n) {
                foreach (\App\Support\Agenda::lengths($key) as $minutes) {
                    $rows = \App\Support\Agenda::of($key, $n, $minutes);
                    $this->assertSame($minutes, array_sum(array_column($rows, 'min')));
                    $this->assertCount(count($rows) * 3, array_filter(array_merge(...array_map('array_values', $rows))));
                }
            }
        }
    }

    public function test_every_class_has_the_same_rule_for_graduating(): void
    {
        $admin = $this->person('admin');
        [$enough, $few, $all] = [$this->person('member'), $this->person('member'), $this->person('member')];
        $class = StudyClass::create(['name' => 'Karama', 'kind' => 'training', 'ready' => 'karama', 'starts_on' => now()->subDays(60)->toDateString(), 'is_open' => true]);
        $class->students()->attach([$enough->id, $few->id, $all->id]);
        $class->weeks()->where('week', '<', 10)->update(['activated_at' => now()]);
        $this->actingAs($admin);
        $mark = fn (int $week, array $who) => $this->putJson("/api/classes/{$class->id}/week", ['week' => $week, 'ids' => array_map(fn ($u) => $u->id, $who)])->assertOk();
        $rows = fn () => collect(collect($this->actingAs($admin)->getJson('/api/classes')->json('classes'))->firstWhere('id', $class->id)['students'])->pluck('graduated_on', 'id');
        foreach (range(1, 6) as $n) {
            $mark($n, [$enough, $few, $all]);
        }
        foreach (range(7, 9) as $n) {
            $mark($n, $n === 7 ? [$enough, $all] : [$all]);
        }
        $this->assertSame([null, null, null], $rows()->values()->all());   // seven, but the class is still going on
        foreach ([$enough, $few, $all] as $u) {
            $this->passes($u, $class->id);
        }

        $this->postJson("/api/classes/{$class->id}/weeks/10/activate", ['active' => true])->assertOk();
        $this->assertSame([now()->toDateString(), null, now()->toDateString()], [$rows()[$enough->id], $rows()[$few->id], $rows()[$all->id]]);
        $this->assertTrue(Notice::where('user_id', $enough->id)->where('text_sw', 'Hongera, umehitimu darasa: Karama. Cheti chako kiko tayari.')->exists());
        $this->assertNull($enough->fresh()->completed_on);   // the journey and its certificate are apart
        $mine = $this->actingAs($enough)->getJson('/api/state')->json('my_classes') ?? $this->getJson('/api/state')->json('state.my_classes');
        $this->assertSame([7, [1, 2, 3, 4, 5, 6, 7], now()->toDateString()], [$mine[0]['needed'], $mine[0]['weeks'], $mine[0]['graduated_on']]);

        // its own certificate: same design, own colour, name and numbers
        $card = \App\Models\Certificate::where('user_id', $enough->id)->sole();
        $this->assertSame(['karama', 'KDTC/'.now()->year.'/GHS/', '10 weeks', 'Karama'], [$card->design, substr($card->number, 0, -3), $card->attended, $mine[0]['certificate']['course_sw']]);
        $this->get("/export/certificate/{$card->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(file_get_contents(resource_path('certificate/karama.jpg')), $this->get('/files/certificate-design?d=karama')->assertOk()->getContent());   // no key here, so without signatures
        $this->get('/files/certificate-design?d=wito')->assertNotFound();
        $this->get('/files/certificate-design')->assertNotFound();
        $this->get("/cheti/{$card->token}")->assertOk()->assertSee('Karama');
        $this->actingAs($admin)->getJson('/api/certificates')->assertOk()->assertJsonCount(7, 'samples')->assertJsonCount(2, 'rows');

        $mark(7, [$all]);   // a correction
        $this->assertNotNull($card->fresh()->revoked_at);
        $this->assertNull($rows()[$enough->id]);
        $mark(10, [$few]);   // the seventh, after the last lesson opened
        $this->assertNotNull($rows()[$few->id]);
        $this->assertSame(5, StudyClass::create(['name' => 'Fupi', 'kind' => 'training', 'lessons' => 5, 'starts_on' => now()->toDateString()])->needed());
    }
}
