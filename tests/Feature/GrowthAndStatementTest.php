<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\GrowthCheck;
use App\Models\Project;
use App\Models\StudyClass;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthAndStatementTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CoreSeeder::class);
    }

    private function person(string $role = 'member', array $more = []): User
    {
        return User::create($more + ['name' => ucfirst($role), 'phone' => '+255711000'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member'])->fresh();
    }

    private function answers(int $value): array
    {
        return collect(config('growth.areas'))->flatMap(fn ($a, $k) => [$k.'_1' => $value, $k.'_2' => $value])->all();
    }

    public function test_statement_balances_for_every_kind_of_period(): void
    {
        [$a, $b] = [Fund::find(1), Fund::find(2)];
        foreach ([[$a, '2025-12-31', 1000], [$a, '2026-01-01', 200], [$b, '2026-03-31', 300], [$a, '2026-04-01', 400], [$a, '2026-07-01', 500], [$b, '2026-12-31', 600]] as [$f, $day, $n]) {
            Contribution::create(['payer_name' => 'x', 'fund_id' => $f->id, 'amount' => $n, 'method' => 'Cash', 'paid_on' => $day, 'status' => 'confirmed']);
        }
        Contribution::create(['payer_name' => 'x', 'fund_id' => 1, 'amount' => 9999, 'method' => 'Cash', 'paid_on' => '2026-02-01', 'status' => 'voided']);
        foreach ([['2026-02-10', 150], ['2026-08-10', 250]] as [$day, $n]) {
            Expense::create(['department_id' => Department::first()->id, 'fund_id' => 1, 'project_id' => Project::first()->id, 'description' => 'x', 'amount' => $n, 'requested_on' => $day, 'paid_on' => $day, 'status' => 'paid']);
        }
        $this->actingAs($this->person('treasurer'));
        $get = fn ($type, $n, $year = 2026) => $this->getJson("/api/statement?type=$type&year=$year&number=$n")->assertOk()->json();
        foreach ([['month', 1, 1000, 200, 0, 1200], ['month', 2, 1200, 0, 150, 1050], ['quarter', 1, 1000, 500, 150, 1350], ['quarter', 2, 1350, 400, 0, 1750], ['half', 1, 1000, 900, 150, 1750], ['half', 2, 1750, 1100, 250, 2600], ['year', 1, 1000, 2000, 400, 2600]] as [$type, $n, $open, $in, $out, $close]) {
            $s = $get($type, $n);
            $this->assertSame([$open, $in, $out, $close], [$s['opening'], $s['income'], $s['spent'], $s['closing']], "$type $n");
            $this->assertSame($s['spent'], array_sum(array_column($s['projects'], 'out')));
            $this->assertSame($s['income'], array_sum(array_column($s['months'], 'in')));
        }
        $this->assertSame(['2026-02-01', '2026-02-28'], array_values(array_intersect_key($get('month', 2), ['from' => 1, 'to' => 1])));
        $this->assertSame(1000, $get('month', 1)['income_before']);
        $this->getJson('/api/statement?type=quarter&year=2026&number=5')->assertStatus(422);
        $this->assertStringContainsString('"Salio la kufunga",,2600', $this->get('/export/statement.csv?type=year&year=2026&number=1')->assertOk()->streamedContent());
        $this->actingAs($this->person('leader'))->getJson('/api/statement?type=year&year=2026&number=1')->assertForbidden();
    }

    public function test_growth_answers_stay_private(): void
    {
        $admin = $this->person('admin');
        $teacher = $this->person('member', ['name' => 'Teacher']);
        $student = $this->person('member', ['name' => 'Asha']);
        StudyClass::create(['name' => 'D1', 'teacher_id' => $teacher->id, 'starts_on' => '2026-06-01'])->students()->attach($student->id);

        $this->actingAs($student)->postJson('/api/growth', ['answers' => ['word_1' => 3], 'shared' => false, 'for_leaders' => false])->assertStatus(422);
        $this->assertSame(1, $this->getJson('/api/state')->json('state.counts.growth'));
        $this->postJson('/api/growth', ['answers' => $this->answers(3) + ['evil' => 5], 'next_step' => 'my secret step', 'shared' => false, 'for_leaders' => false])->assertOk()->assertJsonPath('state.counts.growth', 0);
        $this->assertArrayNotHasKey('evil', GrowthCheck::first()->answers);
        $this->assertStringNotContainsString('my secret step', $this->actingAs($teacher)->getJson('/api/growth')->getContent());
        $view = $this->actingAs($admin)->getJson('/api/growth');
        $this->assertStringNotContainsString('my secret step', $view->getContent());
        $view->assertJsonPath('overview.took_part', 1)->assertJsonPath('overview.now', null);
        $this->assertNull($this->actingAs($student)->getJson('/api/growth')->json('overview'));

        // the second one in the same month replaces the first, and now it is shared with the teacher only
        $this->postJson('/api/growth', ['answers' => $this->answers(4), 'next_step' => 'my secret step', 'shared' => true, 'for_leaders' => false])->assertOk();
        $this->assertSame(1, GrowthCheck::count());
        $this->actingAs($teacher)->getJson('/api/growth')->assertJsonPath('shared.0.name', 'Asha')->assertJsonPath('shared.0.areas.word', 4);
        $this->assertStringNotContainsString('my secret step', $this->actingAs($admin)->getJson('/api/growth')->getContent());
        $this->deleteJson('/api/growth/'.GrowthCheck::first()->id)->assertNotFound();
    }

    public function test_group_average_needs_five_people_and_compares_the_same_people(): void
    {
        $admin = $this->person('admin');
        for ($i = 0; $i < 5; $i++) {
            $u = $this->person();
            GrowthCheck::create(['user_id' => $u->id, 'taken_on' => now()->subDays(100)->toDateString(), 'answers' => $this->answers(2)]);
            GrowthCheck::create(['user_id' => $u->id, 'taken_on' => now()->subDays(2)->toDateString(), 'answers' => $this->answers(4)]);
        }
        $o = $this->actingAs($admin)->getJson('/api/growth')->json('overview');
        $this->assertEquals([5, 2, 4, 4], [$o['compared'], $o['first']['word'], $o['last']['word'], $o['now']['prayer']]);
        $this->assertSame(6, $o['steps']['joined']);
    }

    public function test_administrator_analyses_only_those_who_agreed(): void
    {
        [$admin, $leader] = [$this->person('admin'), $this->person('leader')];
        [$asha, $juma, $neema] = [$this->person('member', ['name' => 'Asha', 'department_id' => 1]), $this->person('member', ['name' => 'Juma', 'department_id' => 1]), $this->person('member', ['name' => 'Neema'])];
        GrowthCheck::create(['user_id' => $asha->id, 'taken_on' => now()->subDays(100)->toDateString(), 'answers' => $this->answers(5)]);
        $this->actingAs($asha)->postJson('/api/growth', ['answers' => $this->answers(3), 'shared' => false])->assertJsonValidationErrors('for_leaders');
        $this->postJson('/api/growth', ['answers' => ['prayer_1' => 1, 'prayer_2' => 2] + $this->answers(3), 'next_step' => 'Kuomba', 'shared' => false, 'for_leaders' => true])->assertOk();
        $this->getJson('/api/growth')->assertJsonPath('advice.prayer.verse.en', '1 Thessalonians 5:17')->assertJsonMissingPath('advice.prayer.leader');
        $this->actingAs($juma)->postJson('/api/growth', ['answers' => $this->answers(1), 'next_step' => 'Siri', 'shared' => false, 'for_leaders' => false])->assertOk();

        $this->getJson('/api/growth/analysis')->assertForbidden();
        $this->actingAs($leader)->getJson('/api/growth/analysis')->assertForbidden();
        $a = $this->actingAs($admin)->getJson('/api/growth/analysis')->assertOk();
        $a->assertJsonCount(1, 'people')->assertJsonPath('people.0.name', 'Asha')->assertJsonPath('people.0.attention', true)->assertJsonPath('people.0.low_items', ['prayer_1', 'prayer_2'])
            ->assertJsonPath('people.0.change', null)->assertJsonPath('area_results.0.key', 'prayer')->assertJsonPath('private', ['Juma'])->assertJsonPath('groups.0.answered', 1);
        $this->assertStringNotContainsString('Siri', $a->getContent());
        $this->assertContains('Neema', $a->json('missing'));

        $this->postJson('/api/growth/remind')->assertOk();
        $this->postJson('/api/growth/remind')->assertOk();
        $this->assertSame(1, \App\Models\Notice::where('user_id', $neema->id)->count());
        $this->assertSame(0, \App\Models\Notice::where('user_id', $asha->id)->count());

        $id = GrowthCheck::where('user_id', $asha->id)->latest('id')->value('id');
        $this->putJson("/api/growth/$id", ['for_leaders' => true])->assertNotFound();
        $this->actingAs($asha)->putJson("/api/growth/$id", ['for_leaders' => false])->assertOk();
        $this->actingAs($admin)->getJson('/api/growth/analysis')->assertJsonCount(0, 'people');
    }

    public function test_an_average_never_reveals_one_private_person(): void
    {
        for ($i = 0; $i < 6; $i++) {
            GrowthCheck::create(['user_id' => $this->person()->id, 'taken_on' => now()->toDateString(), 'answers' => $this->answers($i ? 4 : 1), 'for_leaders' => $i > 0]);
        }
        $this->assertEquals(4, $this->actingAs($this->person('admin'))->getJson('/api/growth')->json('overview.now.word'));
    }
}
