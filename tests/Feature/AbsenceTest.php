<?php

namespace Tests\Feature;

use App\Models\Absence;
use App\Models\Activity;
use App\Models\Notice;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AbsenceTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 1000;

    private function person(string $role = 'member'): User { return User::create(['name' => "$role {$this->n}", 'phone' => '+25571200'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh(); }

    private function event(string $title, string $day, array $more = []): Activity { return Activity::create($more + ['title_sw' => $title, 'title_en' => $title, 'starts_on' => $day]); }

    private function said(User $u): int { return Notice::where('user_id', $u->id)->where('page', 'absence-list')->count(); }

    public function test_a_member_chooses_what_to_miss_and_the_leaders_know(): void
    {
        [$admin, $teacher, $other, $m] = [$this->person('admin'), $this->person('leader'), $this->person('leader'), $this->person()];
        $special = $this->event('Kongamano', now()->addDays(20)->toDateString(), ['ends_on' => now()->addDays(22)->toDateString()]);
        $month = $this->event('Semina', now()->addMonthsNoOverflow(2)->startOfMonth()->toDateString(), ['month_only' => true]);
        $past = $this->event('Zamani', now()->subDay()->toDateString());
        $gone = $this->event('Limefutwa', now()->addDay()->toDateString(), ['cancelled' => true]);
        $class = StudyClass::create(['name' => 'Wito', 'kind' => 'training', 'starts_on' => now()->addDays(3)->toDateString(), 'lessons' => 10, 'is_open' => true, 'enrolling' => true, 'teacher_id' => $teacher->id])->fresh();
        $week = $class->weeks()->orderBy('week')->first();

        $keys = fn () => collect($this->getJson('/api/absences')->assertOk()->json('sessions'))->map(fn ($s) => $s['type'].'-'.$s['id'])->all();
        $this->actingAs($m);
        $this->assertContains("event-{$special->id}", $keys());
        $this->assertContains("event-{$month->id}", $keys());
        $this->assertNotContains("class-{$week->id}", $keys());   // not enrolled
        $class->students()->attach($m);
        $this->assertContains("class-{$week->id}", $keys());

        // offered: the next special event and the next lesson, not everything that is planned
        $next = collect($this->getJson('/api/absences')->json('sessions'))->where('next', true)->map(fn ($s) => $s['type'].'-'.$s['id'])->values()->all();
        $this->assertSame(["class-{$week->id}", "event-{$special->id}"], $next);

        $send = fn (array $items, string $reason = 'travel', ?string $note = null) => $this->postJson('/api/absences', ['items' => $items, 'reason' => $reason, 'note' => $note]);
        $send([])->assertJsonValidationErrors('items');
        $send(["event-{$past->id}"])->assertJsonValidationErrors('items');
        $send(["event-{$gone->id}"])->assertJsonValidationErrors('items');
        $send(["event-{$special->id}"], 'nothing')->assertJsonValidationErrors('reason');
        $send(["event-{$special->id}"], 'other')->assertJsonValidationErrors('note');
        $special->people()->attach($m->id, ['going' => true]);
        $send(["event-{$special->id}", "event-{$month->id}", "class-{$week->id}"], 'travel', 'Naenda Mwanza')->assertOk();
        $this->assertSame(3, Absence::count());
        $this->assertFalse((bool) $special->people()->first()->pivot->going);
        // one notice for all three; the teacher hears of the lesson alone; the note is not in it
        $this->assertSame([1, 1, 0], [$this->said($admin), $this->said($teacher), $this->said($other)]);
        $words = Notice::where('user_id', $teacher->id)->where('page', 'absence-list')->value('text_sw');
        $this->assertStringContainsString('Wito', $words);
        $this->assertStringNotContainsString('Kongamano', $words);
        $this->assertStringNotContainsString('Naenda Mwanza', $words);

        // who may read it
        $this->getJson('/api/absences/all')->assertForbidden();
        $this->actingAs($other)->getJson('/api/absences/all')->assertForbidden();
        $this->actingAs($teacher)->getJson('/api/absences/all')->assertOk()->assertJsonCount(1, 'list')->assertJsonPath('list.0.people.0.note', 'Naenda Mwanza');
        $this->actingAs($admin)->getJson('/api/state')->assertJsonPath('state.counts.absences', 2);
        $this->getJson('/api/absences/all')->assertJsonCount(3, 'list');
        $this->getJson('/api/state')->assertJsonPath('state.counts.absences', 0);
        $list = collect($this->getJson('/api/attendance?date='.$special->starts_on)->json('lists'))->firstWhere('title_sw', 'Kongamano');
        $this->assertSame([$m->id, 'travel', false], [$list['people'][0]['id'], $list['people'][0]['away']['reason'], $list['people'][0]['came']]);
        $list = collect($this->getJson('/api/attendance?date='.$week->held_on)->json('lists'))->firstWhere('type', 'class');
        $this->assertSame('travel', $list['people'][0]['away']['reason']);

        // the member sees that it was read, and may come after all
        $mine = collect($this->actingAs($m)->getJson('/api/absences')->json('sessions'))->firstWhere('id', $special->id);
        $this->assertTrue($mine['absence']['seen']);
        $this->actingAs($other)->deleteJson("/api/absences/{$mine['absence']['id']}")->assertNotFound();
        $this->actingAs($m)->postJson("/api/activities/{$special->id}/going", ['going' => true])->assertOk();
        $this->deleteJson('/api/absences/'.Absence::where('class_week_id', $week->id)->value('id'))->assertOk();
        $this->assertSame(1, Absence::count());
        $this->assertSame([3, 2], [$this->said($admin), $this->said($teacher)]);
        $away = collect(app(\App\Services\Together::class)->people(now()->toImmutable(), now()->toImmutable()->addMonths(3)))->firstWhere('key', 'away');
        $this->assertSame(['Travelling', 'Safari'], $away['rows'][0][0]);
    }
}
