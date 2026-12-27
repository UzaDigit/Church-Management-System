<?php

namespace Tests\Feature;

use App\Models\BiblePlan;
use App\Models\Notice;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BibleTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CoreSeeder::class);
        $this->withHeader('X-Locale', 'en');
        $this->travelTo(now()->setTime(12, 0));
    }

    private function person(string $role = 'member', array $more = []): User
    {
        return User::create($more + ['name' => ucfirst($role).' '.$this->n, 'phone' => '+255711000'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
    }

    public function test_the_calendar_covers_the_whole_bible_once(): void
    {
        $books = collect(config('bible.books'));
        $this->assertSame([66, 1189, 929], [$books->count(), $books->sum(2), $books->take(39)->sum(2)]);
        $asha = $this->person();
        $this->actingAs($asha)->getJson('/api/bible')->assertOk()->assertJsonPath('mine', null);
        $this->getJson('/api/state')->assertJsonPath('state.counts.bible', 0);
        $this->postJson('/api/bible', ['days' => 5])->assertJsonValidationErrors('days');
        foreach ([180, 260, 365, 730] as $days) {
            $this->postJson('/api/bible', ['days' => $days])->assertOk();
            $calendar = $this->getJson('/api/bible')->json('mine.calendar');
            $this->assertCount($days, $calendar);
            $this->assertEqualsCanonicalizing(range(1, 1189), array_merge(...$calendar));
            $this->assertNotContains([], $calendar);
        }
        $this->postJson('/api/bible', ['days' => 180])->assertOk();
        $first = $this->getJson('/api/bible')->json('mine.calendar.0');
        $this->assertSame([1, 2, 3, 4, 5, 6, 930, 931], $first);   // Genesis 1-6 and Matthew 1-2
        $this->postJson('/api/bible', ['days' => 260])->assertOk();
        foreach ($this->getJson('/api/bible')->json('mine.calendar') as $day) {
            $this->assertSame([true, true], [$day[0] <= 929, end($day) > 929]);   // both Testaments every day
        }
    }

    public function test_reading_counts_and_shows_how_far(): void
    {
        $asha = $this->person();
        $this->actingAs($asha)->putJson('/api/bible/read', ['chapters' => [1], 'read' => true])->assertNotFound();
        $this->postJson('/api/bible', ['days' => 365])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('state.counts.bible', 1);
        $today = $this->getJson('/api/bible')->json('mine.calendar.0');
        $this->putJson('/api/bible/read', ['chapters' => [1190], 'read' => true])->assertJsonValidationErrors('chapters.0');
        $this->putJson('/api/bible/read', ['chapters' => $today, 'read' => true])->assertOk()->assertJsonPath('mine.read', count($today))->assertJsonPath('mine.streak', 1)->assertJsonPath('mine.status', 'on_time');
        $this->putJson('/api/bible/read', ['chapters' => $today, 'read' => true])->assertJsonPath('mine.read', count($today));   // never twice
        $this->getJson('/api/state')->assertJsonPath('state.counts.bible', 0);
        $this->putJson('/api/bible/read', ['chapters' => [$today[0]], 'read' => false])->assertJsonPath('mine.read', count($today) - 1);

        $this->travel(8)->days();
        $mine = $this->getJson('/api/bible')->json('mine');
        $this->assertSame('behind', $mine['status']);
        $this->assertEqualsWithDelta(7, $mine['late'], 1);
        $this->travel(10)->days();
        $this->getJson('/api/bible')->assertJsonPath('mine.status', 'stopped');

        // shared out again from today: nothing read is asked for again, and nobody is behind
        $this->postJson('/api/bible', ['days' => 365])->assertOk();
        $mine = $this->getJson('/api/bible')->json('mine');
        $this->assertSame([0, 1189 - count($today) + 1], [$mine['late'], count(array_merge(...$mine['calendar']))]);
        $this->assertSame(now()->subDays(18)->toDateString(), $mine['since']);
    }

    public function test_finishing_and_the_report(): void
    {
        [$admin, $asha, $juma] = [$this->person('admin'), $this->person('member', ['name' => 'Asha']), $this->person('member', ['name' => 'Juma'])];
        $this->actingAs($asha)->postJson('/api/bible', ['days' => 365])->assertOk();
        DB::table('bible_reads')->insert(array_map(fn ($c) => ['user_id' => $asha->id, 'chapter' => $c, 'read_on' => now()->toDateString()], range(2, 1189)));
        $this->postJson('/api/bible/again', ['days' => 365])->assertStatus(409);
        $this->putJson('/api/bible/read', ['chapters' => [1], 'read' => true])->assertOk()->assertJsonPath('finished', true)->assertJsonPath('mine.percent', 100)->assertJsonPath('mine.status', 'finished');
        $this->assertSame(1, Notice::where('user_id', $admin->id)->where('page', 'bible-report')->count());
        $this->getJson('/api/bible/report')->assertForbidden();
        $this->getJson("/api/bible/report/{$asha->id}")->assertForbidden();
        $this->get('/export/bible.csv')->assertForbidden();

        $this->actingAs($admin)->getJson('/api/bible/report')->assertOk()->assertJsonPath('rows.1.name', 'Asha')->assertJsonPath('rows.1.status', 'finished')->assertJsonPath('rows.2.status', 'none')->assertJsonPath('weeks.9.chapters', 1189);
        $this->getJson("/api/bible/report/{$asha->id}")->assertOk()->assertJsonCount(1189, 'chapters');
        $this->getJson("/api/bible/report/{$juma->id}")->assertNotFound();
        $this->assertStringContainsString('Amemaliza', $this->get('/export/bible.csv')->assertOk()->streamedContent());
        $this->postJson('/api/bible/remind', ['who' => 'none'])->assertOk();
        $this->postJson('/api/bible/remind', ['who' => 'none'])->assertOk();
        $this->assertSame([1, 1], [Notice::where('user_id', $juma->id)->count(), Notice::where('user_id', $asha->id)->where('page', 'bible')->count()]);   // Asha was told that she finished

        $this->actingAs($asha)->postJson('/api/bible/again', ['days' => 730])->assertOk();
        $this->assertSame([0, 1, null], [DB::table('bible_reads')->count(), BiblePlan::first()->times, BiblePlan::first()->finished_on]);
        $this->assertSame(1189, collect($this->postJson('/api/public/visit')->json('rows'))->firstWhere('key', 'chapters')['value']);
    }
}
