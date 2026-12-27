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

    public function test_members_read_only_the_parts_shared_with_them(): void
    {
        $this->seed(CoreSeeder::class);
        $this->travelTo('2027-04-10');
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['messageId' => 'x'], 201)]);
        [$admin, $asha, $juma] = [$this->person('admin'), $this->person('member', ['name' => 'Asha', 'email' => 'asha@example.com']), $this->person('member', ['name' => 'Juma'])];
        $p = Project::first();
        $p->update(['budget' => 987654]);
        Contribution::create(['payer_name' => 'Giver Name', 'fund_id' => \App\Models\Fund::first()->id, 'amount' => 454545, 'method' => 'Cash', 'paid_on' => '2027-02-01', 'status' => 'confirmed']);
        $key = ['type' => 'quarter', 'year' => 2027, 'number' => 1];
        $this->actingAs($admin)->putJson('/api/kdtc-report', $key + ['texts' => ['message' => 'Karibuni sana', 'challenges' => 'Siri ya uongozi']])->assertOk();
        $this->postJson('/api/kdtc-report/shares', $key + ['members' => [$asha->id], 'parts' => ['nonsense']])->assertJsonValidationErrors('parts.0');
        $this->postJson('/api/kdtc-report/shares', $key + ['members' => [$asha->id, 9999], 'parts' => ['message']])->assertJsonValidationErrors('members');
        $this->postJson('/api/kdtc-report/shares', $key + ['members' => [$asha->id], 'parts' => ['projects', 'message', 'summary'], 'email' => true])->assertOk();
        $this->assertSame(1, \App\Models\Notice::where('user_id', $asha->id)->where('page', 'shared-reports')->count());
        $id = \App\Models\PeriodReport::first()->id;
        $this->assertNull(\App\Models\ReportShare::first()->emailed_at);   // email is not connected yet
        \App\Models\Setting::updateOrCreate(['key' => 'mail'], ['value' => ['key' => \Illuminate\Support\Facades\Crypt::encryptString('k'), 'from' => 'kdtc@example.com', 'name' => 'KDTC']]);
        $this->postJson('/api/kdtc-report/shares/'.\App\Models\ReportShare::first()->id.'/email')->assertOk();
        $this->assertNotNull(\App\Models\ReportShare::first()->emailed_at);
        \Illuminate\Support\Facades\Http::assertSent(fn ($q) => str_contains($q['htmlContent'], "/app/shared-reports/$id") && $q['messageVersions'][0]['to'][0]['email'] === 'asha@example.com');

        $r = $this->actingAs($asha)->getJson("/api/shared-reports/$id")->assertOk()->assertJsonPath('parts', ['message', 'summary', 'projects'])->assertJsonPath('texts.message', 'Karibuni sana');
        $this->assertSame(['from', 'to', 'finished', 'made_on', 'projects', 'headline'], array_values(array_intersect(['from', 'to', 'finished', 'made_on', 'projects', 'headline'], array_keys($r->json('figures')))));
        $this->assertCount(6, $r->json('figures'));
        foreach (['454545', '987654', 'Siri ya uongozi', 'Giver Name', 'spent'] as $secret) {
            $this->assertStringNotContainsString($secret, $r->getContent());
        }
        $zip = new \ZipArchive;
        $zip->open($this->get("/export/shared-report/$id.docx?lang=en")->assertOk()->baseResponse->getFile()->getPathname());
        $xml = $zip->getFromName('word/document.xml');
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('Karibuni sana', $xml);
        foreach (['454,545', '987,654', 'Siri ya uongozi', 'Opening balance'] as $secret) {
            $this->assertStringNotContainsString($secret, $xml);
        }
        $this->getJson('/api/kdtc-report?type=quarter&year=2027&number=1')->assertForbidden();
        $this->getJson('/api/kdtc-report/shares?type=quarter&year=2027&number=1')->assertForbidden();
        $this->actingAs($juma)->getJson("/api/shared-reports/$id")->assertNotFound();
        $this->get("/export/shared-report/$id.docx")->assertNotFound();

        // sharing again changes the parts without a second notice; removing closes the door
        $this->actingAs($admin)->postJson('/api/kdtc-report/shares', $key + ['members' => [$asha->id], 'parts' => ['finance']])->assertOk();
        $list = $this->getJson('/api/kdtc-report/shares?type=quarter&year=2027&number=1')->assertOk()->assertJsonPath('shares.0.parts', ['finance'])->assertJsonPath('shares.0.opened', '2027-04-10')->json('shares');
        $this->assertSame(1, \App\Models\Notice::where('user_id', $asha->id)->where('page', 'shared-reports')->count());
        $this->actingAs($asha)->getJson("/api/shared-reports/$id")->assertJsonPath('figures.finance.income', 454545)->assertJsonMissingPath('texts.message');
        $this->actingAs($admin)->deleteJson('/api/kdtc-report/shares/'.$list[0]['id'])->assertOk();
        $this->actingAs($asha)->getJson("/api/shared-reports/$id")->assertNotFound();
    }
}
