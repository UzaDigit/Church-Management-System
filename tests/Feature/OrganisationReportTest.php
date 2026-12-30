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
        // nothing is shared before everyone has signed
        $try = fn () => $this->actingAs($admin)->postJson('/api/kdtc-report/shares', $key + ['members' => [$asha->id], 'parts' => ['message']]);
        $try()->assertStatus(409);
        $ink = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('favicon.png')));
        $this->putJson('/api/kdtc-report/signatures', $key + ['people' => [['user_id' => $juma->id, 'role' => 'Imeandaliwa na'], ['user_id' => $admin->id, 'role' => 'Approved by']]])->assertOk();
        $id = \App\Models\PeriodReport::first()->id;
        $this->postJson("/api/sign-reports/$id", ['image' => $ink, 'agree' => true])->assertStatus(409);   // not completed yet
        $this->postJson('/api/kdtc-report/complete', $key)->assertOk();
        $this->postJson("/api/sign-reports/$id", ['image' => 'data:image/png;base64,'.base64_encode('no picture'), 'agree' => true])->assertJsonValidationErrors('image');
        $this->postJson("/api/sign-reports/$id", ['image' => $ink, 'agree' => true])->assertOk();
        $try()->assertStatus(409);
        $this->actingAs($asha)->postJson("/api/sign-reports/$id", ['image' => $ink, 'agree' => true])->assertNotFound();
        $this->actingAs($admin)->postJson('/api/kdtc-report/signatures/remind', $key)->assertOk();
        $this->assertSame(2, \App\Models\Notice::where('user_id', $juma->id)->where('page', 'sign-reports')->count());
        $this->actingAs($juma)->getJson("/api/sign-reports/$id")->assertOk()->assertJsonPath('signatures.0.role_en', 'Prepared by');
        $this->postJson("/api/sign-reports/$id", ['image' => $ink, 'agree' => true])->assertOk();
        $this->postJson("/api/sign-reports/$id", ['image' => $ink, 'agree' => true])->assertStatus(409);
        $this->actingAs($admin);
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
        $this->assertSame($ink, $r->json('signatures.1.image'));
        foreach (['454545', '987654', 'Siri ya uongozi', 'Giver Name', 'spent'] as $secret) {
            $this->assertStringNotContainsString($secret, $r->getContent());
        }
        $zip = new \ZipArchive;
        $zip->open($this->get("/export/shared-report/$id.docx?lang=en")->assertOk()->baseResponse->getFile()->getPathname());
        $xml = $zip->getFromName('word/document.xml');
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertNotFalse($zip->getFromName('word/media/signature2.png'));
        $this->assertNotFalse(simplexml_load_string($zip->getFromName('word/_rels/document.xml.rels')));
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
        // reopened: the signatures go, and it is closed to everyone until signed again
        $this->actingAs($admin)->postJson('/api/kdtc-report/reopen', $key)->assertOk();
        $this->assertSame(0, \App\Models\ReportSignature::whereNotNull('signed_at')->count());
        $this->actingAs($asha)->getJson("/api/shared-reports/$id")->assertStatus(409);
        $this->actingAs($admin)->deleteJson('/api/kdtc-report/shares/'.$list[0]['id'])->assertOk();
        $this->actingAs($asha)->getJson("/api/shared-reports/$id")->assertNotFound();
    }

    public function test_analytics_compare_with_the_period_before(): void
    {
        $this->seed(CoreSeeder::class);
        $this->travelTo('2027-04-10 12:00');
        $admin = $this->person('admin', ['joined_on' => '2026-06-01']);
        [$a, $b] = [$this->person('member', ['name' => 'Asha Siri', 'joined_on' => '2027-02-02']), $this->person('member', ['joined_on' => '2026-11-02'])];
        $fund = \App\Models\Fund::first()->id;
        foreach ([['2026-12-05', 1000], ['2027-02-05', 4000], ['2027-04-02', 2000]] as [$day, $n]) {
            Contribution::create(['user_id' => $a->id, 'payer_name' => 'Asha Siri', 'fund_id' => $fund, 'amount' => $n, 'method' => 'Cash', 'paid_on' => $day, 'status' => 'confirmed']);
        }
        foreach (['2027-02-10' => [$a, $b], '2027-04-04' => [$b]] as $day => $people) {
            Activity::create(['title_sw' => 'Ibada', 'title_en' => 'Service', 'starts_on' => $day])->people()->attach(collect($people)->mapWithKeys(fn ($u) => [$u->id => ['attended' => true]])->all());
        }
        $get = fn (string $section, string $from = '2027-01-01') => $this->actingAs($admin)->getJson("/api/analytics/$section?from=$from&to=2027-04-10")->assertOk();
        foreach (\App\Services\Analytics::open($admin) as $section) {
            $get($section);
        }
        $f = $get('finance', '2027-01-01')->assertJsonPath('unit', 'week')->json();
        $this->assertSame([6000, 1000, 7000], [$f['income']['total'], $f['income']['total_before'], $f['balance']['total']]);
        $this->assertSame(6000, array_sum($f['income']['now']));
        $this->assertNull($f['top_share']);
        $this->assertStringNotContainsString('Asha', json_encode($f));
        $m = $get('members', '2026-11-01')->assertJsonPath('unit', 'month')->json();
        $this->assertSame([3, 2], [$m['total']['total'], $m['joined']['total']]);
        $this->assertSame([100, 0, 0], collect($m['cohorts'])->firstWhere('month', '2027-02')['kept']);
        $e = $get('engagement')->json();
        $this->assertSame([2, 3, ['Asha Siri']], [$e['engaged']['total'], $e['visits']['total'], array_column($e['drifting']['people'], 'name')]);
        $this->assertNull($this->actingAs($this->person('treasurer'))->getJson('/api/analytics/engagement?from=2027-01-01&to=2027-04-10')->assertOk()->json('drifting.people'));
        // all sections in one file
        foreach (['docx' => 'word/document.xml', 'xlsx' => 'xl/worksheets/sheet1.xml'] as $format => $inside) {
            foreach (['sw', 'en'] as $lang) {
                $zip = new \ZipArchive;
                $zip->open($this->actingAs($admin)->get("/export/analytics.$format?from=2026-11-01&to=2027-04-10&lang=$lang")->assertOk()->baseResponse->getFile()->getPathname());
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    str_ends_with($zip->getNameIndex($i), '.xml') && $this->assertNotFalse(simplexml_load_string($zip->getFromIndex($i)), $zip->getNameIndex($i));
                }
                $this->assertNotFalse($zip->getFromName($inside));
            }
        }
        $this->assertSame(count(\App\Services\Analytics::open($admin)), substr_count($zip->getFromName('xl/workbook.xml'), '<sheet '));
        $this->actingAs($b)->get('/export/analytics.xlsx?from=2027-01-01&to=2027-04-10&sections=finance')->assertForbidden();
        $zip->open($this->get('/export/analytics.xlsx?from=2027-01-01&to=2027-04-10')->assertOk()->baseResponse->getFile()->getPathname());
        $this->assertSame(1, substr_count($zip->getFromName('xl/workbook.xml'), '<sheet '));
        // a member: only their own figures; a leader: their team and what they look after
        $q = '?from=2027-01-01&to=2027-04-10';
        foreach (array_diff(\App\Services\Analytics::SECTIONS, ['mine']) as $section) {
            $this->actingAs($b)->getJson("/api/analytics/$section$q")->assertForbidden();
        }
        $this->actingAs($a)->getJson("/api/analytics/mine$q")->assertOk()->assertJsonPath('gifts.total', 6000)->assertJsonPath('visits.total', 1);
        $this->actingAs($b)->getJson("/api/analytics/mine$q")->assertOk()->assertJsonPath('gifts.total', 0)->assertJsonPath('visits.total', 2);
        $home = Department::first();
        $a->update(['department_id' => $home->id]);
        $leader = $this->person('leader', ['department_id' => $home->id, 'position' => 'leader']);
        $this->assertContains('team', $this->actingAs($leader)->getJson('/api/state')->json('state.me.can.analytics'));
        $team = $this->getJson("/api/analytics/team$q")->assertOk();
        $this->assertSame(['Asha Siri', 'Leader'], array_column($team->json('people'), 'name'));
        $this->assertStringNotContainsString('6000', $team->getContent());
        $this->getJson("/api/analytics/finance$q")->assertForbidden();
    }

    public function test_leaders_write_for_their_own_department(): void
    {
        $this->seed(CoreSeeder::class);
        $this->travelTo('2027-04-10');
        [$one, $two] = Department::orderBy('id')->limit(2)->get()->all();
        [$admin, $leader, $member] = [$this->person('admin'), $this->person('leader', ['name' => 'Kiongozi Mmoja', 'department_id' => $one->id, 'position' => 'leader']), $this->person('member', ['department_id' => $one->id])];
        \App\Models\Task::create(['title' => 'Kusafisha ukumbi', 'department_id' => $one->id, 'done_on' => '2027-02-02']);
        $key = ['type' => 'quarter', 'year' => 2027, 'number' => 1];
        $q = '?type=quarter&year=2027&number=1';
        $this->actingAs($member)->getJson("/api/department-report$q")->assertForbidden();
        // asking for another department still gives their own
        $this->actingAs($leader)->getJson("/api/department-report$q&department_id={$two->id}")->assertOk()->assertJsonPath('department.id', $one->id)->assertJsonPath('figures.done', ['Kusafisha ukumbi']);
        $this->putJson('/api/department-report', $key + ['send' => true, 'texts' => ['plans' => 'x']])->assertJsonValidationErrors('texts.work');
        $this->putJson('/api/department-report', $key + ['send' => false, 'texts' => ['work' => 'Tulifanya usafi mkubwa']])->assertOk();
        $this->getJson("/api/department-reports$q")->assertForbidden();
        $seen = fn () => $this->actingAs($admin)->getJson("/api/kdtc-report$q")->assertOk()->json('figures.department_reports');
        $this->assertSame([], $seen());   // a draft is not in the report
        $this->assertSame('draft', $this->getJson("/api/department-reports$q")->assertOk()->json('rows.0.state'));
        $this->postJson('/api/department-reports/remind', $key)->assertOk();
        $this->assertSame(1, \App\Models\Notice::where('user_id', $leader->id)->where('page', 'department-report')->count());
        $this->actingAs($leader)->putJson('/api/department-report', $key + ['send' => true, 'texts' => ['work' => 'Tulifanya usafi mkubwa', 'needs' => 'Fagio']])->assertOk();
        $this->assertSame([['department_id' => $one->id, 'by' => 'Kiongozi Mmoja', 'work' => 'Tulifanya usafi mkubwa', 'needs' => 'Fagio']], $seen());
        $zip = new \ZipArchive;
        $zip->open($this->get("/export/kdtc-report.docx$q&lang=sw")->assertOk()->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('Tulifanya usafi mkubwa', $zip->getFromName('word/document.xml'));
        $this->postJson('/api/department-reports/back', $key + ['department_id' => $one->id, 'note' => 'Ongeza idadi'])->assertOk();
        $this->assertSame([], $seen());
        $this->actingAs($leader)->putJson('/api/department-report', $key + ['send' => true, 'texts' => ['work' => 'Mara ya pili']])->assertOk();
        $this->actingAs($admin)->postJson('/api/kdtc-report/complete', $key)->assertOk();
        $this->actingAs($leader)->putJson('/api/department-report', $key + ['send' => true, 'texts' => ['work' => 'Nimechelewa']])->assertStatus(409);
        $this->assertSame('Mara ya pili', $seen()[0]['work']);
    }

    public function test_weekly_and_monthly_reports_of_kdtc_and_of_a_department(): void
    {
        $this->seed(CoreSeeder::class);
        $this->travelTo('2027-01-06');
        $department = Department::first();
        $admin = $this->person('admin');
        $leader = $this->person('leader', ['department_id' => $department->id]);
        foreach ([['2026-12-27', 100], ['2026-12-28', 200], ['2027-01-03', 400], ['2027-01-04', 800]] as [$day, $n]) {
            Contribution::create(['payer_name' => 'G', 'fund_id' => \App\Models\Fund::value('id'), 'amount' => $n, 'method' => 'Cash', 'paid_on' => $day, 'status' => 'confirmed']);
        }
        // the week that goes over the new year is week 53 of 2026
        $week = ['type' => 'week', 'year' => 2026, 'number' => 53];
        $f = $this->actingAs($admin)->getJson('/api/kdtc-report?'.http_build_query($week))->assertOk()->json('figures');
        $this->assertSame(['2026-12-28', '2027-01-03', 600, 100, true], [$f['from'], $f['to'], $f['finance']['income'], $f['finance']['income_before'], $f['finished']]);
        $this->getJson('/api/kdtc-report?type=week&year=2027&number=53')->assertStatus(422);
        $this->getJson('/api/kdtc-report?type=month&year=2027&number=13')->assertStatus(422);
        $this->assertSame(300, $this->getJson('/api/kdtc-report?type=month&year=2026&number=12')->assertOk()->json('figures.finance.income'));
        $this->postJson('/api/kdtc-report/complete', ['type' => 'week', 'year' => 2027, 'number' => 1])->assertStatus(409);   // not over yet

        $this->actingAs($leader)->putJson('/api/department-report', $week + ['send' => true, 'texts' => ['work' => 'We served']])->assertOk();
        $this->assertStringContainsString('28/12/2026 - 03/01/2027', \App\Models\Notice::where('user_id', $admin->id)->where('page', 'kdtc-report')->value('text_sw'));
        $this->actingAs($admin)->getJson('/api/kdtc-report?'.http_build_query($week))->assertJsonPath('figures.department_reports.0.work', 'We served');
        $this->postJson('/api/kdtc-report/complete', $week)->assertOk();
        foreach ([$week, ['type' => 'month', 'year' => 2026, 'number' => 12]] as $key) {
            $this->get('/export/kdtc-report.docx?'.http_build_query($key))->assertOk();
        }
    }
}
