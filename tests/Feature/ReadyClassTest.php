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
}
