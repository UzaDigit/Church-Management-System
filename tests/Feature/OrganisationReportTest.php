<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Contribution;
use App\Models\Department;
use App\Models\Expense;
use App\Models\GrowthCheck;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganisationReportTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 100;

    private function person(string $role = 'member', array $more = []): User
    {
        return User::create($more + ['name' => ucfirst($role), 'phone' => '+255711000'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member'])->fresh();
    }

    public function test_the_report_joins_everything_and_keeps_its_figures_when_completed(): void
    {
        $this->seed(CoreSeeder::class);
        $this->travelTo('2027-04-10');
        $admin = $this->person('admin', ['joined_on' => '2026-12-01']);
        $asha = $this->person('member', ['joined_on' => '2027-02-02', 'weeks_completed' => 10, 'completed_on' => '2027-03-20']);
        $give = fn (string $day, int $n) => Contribution::create(['payer_name' => 'Giver Name', 'fund_id' => 1, 'amount' => $n, 'method' => 'Cash', 'paid_on' => $day, 'status' => 'confirmed']);
        $give('2026-12-30', 100);
        $give('2027-02-10', 5000);
        $give('2027-05-01', 900);
        $p = Project::where('nature', 'operations')->first();
        Expense::create(['department_id' => Department::first()->id, 'fund_id' => 1, 'project_id' => $p->id, 'description' => 'x', 'amount' => 2000, 'requested_on' => '2027-03-01', 'paid_on' => '2027-03-02', 'status' => 'paid']);
        $seminar = Activity::create(['title_sw' => 'Semina', 'title_en' => 'Seminar', 'starts_on' => '2027-03-05']);
        $seminar->people()->attach($asha->id, ['attended' => true]);
        GrowthCheck::create(['user_id' => $asha->id, 'taken_on' => '2027-03-01', 'answers' => ['word_1' => 5, 'word_2' => 5], 'next_step' => 'private words']);

        $url = '/api/kdtc-report?type=quarter&year=2027&number=1';
        $key = ['type' => 'quarter', 'year' => 2027, 'number' => 1];
        $r = $this->actingAs($admin)->getJson($url)->assertOk();
        $f = $r->json('figures');
        $this->assertSame([100, 5000, 2000, 3100], [$f['finance']['opening'], $f['finance']['income'], $f['finance']['spent'], $f['finance']['closing']]);
        $this->assertSame([2, 1, 1], [$f['members']['active'], $f['members']['joined'], $f['members']['graduated']]);
        $this->assertSame(['Mahusiano na Familia', 'Semina'], array_column($f['activities']['special'], 'title_sw'));
        $this->assertSame(['Kerygma Days', 'Elimu ya Ujasiriamali na Biashara', 'Wiki 10 za Mabadiliko'], array_column($f['coming'], 'title_sw'));
        $row = collect($f['projects'])->firstWhere('id', $p->id);
        $this->assertSame([2000, 2000], [$row['spent'], $row['spent_all']]);
        $this->assertSame(1, $f['growth']['took_part']);
        $this->assertNull($f['growth']['now']);
        $this->assertStringNotContainsString('private words', $r->getContent());
        $this->assertStringNotContainsString('Giver Name', $r->getContent());

        $texts = ['message' => 'Karibuni', 'projects' => [$p->id => 'Done well'], 'activities' => [$seminar->id => ['note' => 'Good', 'people' => 80]]];
        $this->putJson('/api/kdtc-report', $key + ['texts' => $texts + ['other' => 'x']])->assertStatus(422);
        $this->putJson('/api/kdtc-report', $key + ['texts' => $texts])->assertOk();
        $this->getJson($url)->assertJsonPath('texts.message', 'Karibuni')->assertJsonPath("texts.activities.{$seminar->id}.people", 80);
        $this->postJson('/api/kdtc-report/complete', ['number' => 2] + $key)->assertStatus(409);
        $this->postJson('/api/kdtc-report/complete', $key)->assertOk();
        $give('2027-02-11', 7777);
        $this->getJson($url)->assertJsonPath('figures.finance.income', 5000)->assertJsonPath('completed_by', 'Admin');
        $this->putJson('/api/kdtc-report', $key + ['texts' => $texts])->assertStatus(409);
        $this->postJson('/api/kdtc-report/reopen', $key)->assertOk();
        $this->getJson($url)->assertJsonPath('figures.finance.income', 12777)->assertJsonPath('texts.message', 'Karibuni');

        $this->putJson('/api/kdtc-report', $key + ['texts' => ['message' => "Mstari & <b>mmoja</b>\nMstari wa pili\x07"] + $texts])->assertOk();
        foreach (['/export/kdtc-report.docx?type=quarter&year=2027&number=1&lang=en', '/export/statement.docx?type=year&year=2027&number=1'] as $i => $file) {
            $path = $this->get($file)->assertOk()->baseResponse->getFile()->getPathname();
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            $xml = $zip->getFromName('word/document.xml');
            $this->assertNotFalse(simplexml_load_string($xml));
            $this->assertStringContainsString($i ? 'Jumla ya mapato' : 'Mstari &amp; &lt;b&gt;mmoja&lt;/b&gt;', $xml);
            $this->assertStringNotContainsString('Giver Name', $xml);
            $zip->close();
        }

        $this->assertCount(12, $this->getJson('/api/kdtc-report?type=year&year=2027&number=1')->assertOk()->json('figures.finance.months'));
        $this->actingAs($this->person('treasurer'))->getJson($url)->assertOk();
        $this->putJson('/api/kdtc-report', $key + ['texts' => $texts])->assertForbidden();
        $this->actingAs($this->person('leader'))->getJson($url)->assertForbidden();
    }
}
