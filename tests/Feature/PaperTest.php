<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\Notice;
use App\Models\PaperSignature;
use App\Models\StudyClass;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Signing a report on the screen before it is downloaded. */
class PaperTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 100;

    private function person(string $role): User { return User::create(['name' => ucfirst($role), 'phone' => '+255711000'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh(); }

    private function drawing(): string
    {
        $i = imagecreatetruecolor(200, 80);
        ob_start();
        imagepng($i);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    public function test_reports_are_signed_by_each_person_and_only_for_the_figures_they_read(): void
    {
        $this->seed(CoreSeeder::class);
        $this->travelTo('2026-12-30 11:00');
        $this->withHeader('X-Locale', 'en');
        [$admin, $treasurer, $member] = [$this->person('admin'), $this->person('treasurer'), $this->person('member')];
        $fund = \App\Models\Fund::value('id');
        $give = fn (string $day) => Contribution::create(['payer_name' => 'G', 'fund_id' => $fund, 'amount' => 500, 'method' => 'Cash', 'paid_on' => $day, 'status' => 'confirmed']);
        $give('2026-12-01');
        $q = 'from=2026-12-01&to=2026-12-31';
        $sign = ['image' => $this->drawing(), 'place' => 'prepared', 'agree' => true];

        foreach (['statement', 'accounting'] as $kind) {
            $url = "/api/papers/$kind?$q";
            $this->actingAs($member)->getJson($url)->assertForbidden();
            $this->postJson($url, $sign)->assertForbidden();
            $this->actingAs($treasurer)->postJson($url, ['image' => 'data:image/png;base64,eA=='] + $sign)->assertJsonValidationErrors('image');
            $this->postJson($url, ['agree' => false] + $sign)->assertJsonValidationErrors('agree');
            $this->postJson($url, $sign)->assertOk();
            $this->getJson($url)->assertJsonPath('others.0.name', 'Admin')->assertJsonPath('signed.0.name', 'Treasurer');
            $this->postJson(str_replace('?', '/ask?', $url), ['user_id' => $member->id])->assertStatus(422);
            $this->postJson(str_replace('?', '/ask?', $url), ['user_id' => $admin->id])->assertOk();
            $this->assertSame(1, Notice::where('user_id', $admin->id)->where('page', $kind)->count());
            $this->actingAs($admin)->postJson($url, ['place' => 'approved'] + $sign)->assertOk();
            $this->assertSame(['Treasurer', 'Admin'], array_column($this->getJson("/api/$kind?$q")->json('signatures'), 'name'));
            // two drawings in the Word file
            $path = $this->get("/export/$kind.docx?$q")->assertOk()->baseResponse->getFile()->getPathname();
            $zip = new \ZipArchive;
            $zip->open($path);
            $this->assertSame(2, substr_count($zip->getFromName('word/document.xml'), 'signature '));
            // other dates are another report
            $this->getJson("/api/papers/$kind?from=2026-11-01&to=2026-11-30")->assertJsonPath('signed', []);
        }
        $this->get("/export/accounting.xlsx?$q")->assertOk();
        // a figure changes: nobody has signed these figures
        $give('2026-12-02');
        $this->getJson("/api/papers/statement?$q")->assertJsonPath('signed', [])->assertJsonCount(2, 'fallen');
        $this->assertSame([], $this->getJson("/api/accounting?$q")->json('signatures'));
        $this->postJson("/api/papers/statement?$q", $sign)->assertOk();
        $this->getJson("/api/papers/statement?$q")->assertJsonCount(1, 'signed')->assertJsonPath('fallen', ['Treasurer']);
        $this->deleteJson("/api/papers/statement?$q")->assertOk();
        $this->assertSame(1, PaperSignature::where('kind', 'statement')->count());

        // analytics: the chosen sections, not one's own figures; and the comparison of a class
        $a = "/api/papers/analytics?$q&sections=";
        $this->postJson($a.'mine', $sign)->assertForbidden();
        $this->postJson(str_replace('31&', '30&', $a).'finance,members', $sign)->assertOk();
        $this->getJson(str_replace('31&', '30&', $a).'members,finance')->assertJsonCount(1, 'signed');
        $this->getJson(str_replace('31&', '30&', $a).'members')->assertJsonCount(0, 'signed');
        foreach (['docx', 'xlsx'] as $f) {
            $this->get("/export/analytics.$f?from=2026-12-01&to=2026-12-30&sections=members,finance")->assertOk();
        }
        $class = StudyClass::create(['name' => 'Wito', 'kind' => 'training', 'ready' => 'wito', 'starts_on' => '2027-01-10', 'lessons' => 10, 'is_open' => true]);
        $this->postJson("/api/papers/comparison?class=$class->id", $sign)->assertOk();
        $this->getJson("/api/papers/comparison?class=$class->id")->assertJsonCount(1, 'signed');
        $this->get("/export/class-comparison/$class->id.docx")->assertOk();
        $this->actingAs($treasurer)->getJson("/api/papers/comparison?class=$class->id")->assertForbidden();
    }

    public function test_the_title_at_kdtc_is_not_the_role_in_the_system(): void
    {
        $this->seed(CoreSeeder::class);
        [$admin, $treasurer] = [$this->person('admin'), $this->person('treasurer')];
        $url = '/api/papers/accounting?from=2026-01-01&to=2026-01-31';
        $sign = ['image' => $this->drawing(), 'place' => 'approved', 'agree' => true];
        $role = fn () => $this->getJson($url)->json('signed.0.role_en');
        // "Administrator" is only a role in the system, so it is not written under a signature
        $this->actingAs($admin)->postJson($url, $sign)->assertOk();
        $this->assertSame('Approved by', $role());
        PaperSignature::query()->update(['title_sw' => 'Msimamizi mkuu', 'title_en' => 'Administrator']);   // as it was written before

        $this->actingAs($treasurer)->putJson("/api/members/$admin->id/office", ['office_key' => 'chair'])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/members/$admin->id/office", ['office_key' => 'executive'])->assertOk();
        $this->assertSame('Approved by (Executive Director)', $role());
        $me = $this->getJson('/api/state')->json('state.me');
        $this->assertSame(['Executive Director', 'Administrator', true], [$me['title_en'], $me['role_name_en'], $me['can']['admin']]);
        // a later title does not rewrite what was signed
        $this->putJson("/api/members/$admin->id/office", ['office_key' => 'chair'])->assertOk();
        $this->assertSame('Approved by (Executive Director)', $role());
        $this->assertSame(['Mwenyekiti', 'Chairperson'], $admin->fresh()->title(true));
        $this->putJson("/api/members/$admin->id/office", ['office_key' => 'nothing'])->assertJsonValidationErrors('office_key');
        // the administrator keeps the list: rename, add, and remove what nobody holds
        $list = $this->getJson('/api/leadership')->json('offices.items');
        $rows = fn ($l) => ['items' => array_map(fn ($i) => array_intersect_key($i, array_flip(['key', 'sw', 'en', 'off'])), array_values($l))];
        $new = array_map(fn ($i) => $i['key'] === 'chair' ? ['sw' => 'Mwenyekiti wa Bodi', 'en' => 'Board Chairperson'] + $i : $i, array_filter($list, fn ($i) => $i['key'] !== 'advisor'));
        $new[] = ['key' => null, 'sw' => 'Mwanzilishi', 'en' => 'Founder', 'off' => false];
        $this->putJson('/api/settings/choices/offices', $rows($new))->assertOk();
        $this->assertSame(['Mwenyekiti wa Bodi', 'Board Chairperson'], $admin->fresh()->title());
        $this->assertSame(['executive', 'secretary', 'treasurer', 'chair', 'coordinator'], array_slice(array_column($this->getJson('/api/leadership')->json('offices.items'), 'key'), 0, 5));
        $this->putJson('/api/settings/choices/offices', $rows(array_filter($list, fn ($i) => ! in_array($i['key'], ['chair', 'advisor'], true))))->assertJsonValidationErrors('items');
        $this->putJson("/api/members/$admin->id/office", [])->assertOk();
        $this->assertSame([null, null], $admin->fresh()->title(true));
        $this->assertSame('Administrator', $admin->fresh()->title()[1]);
        $this->assertSame('Treasurer', $treasurer->title(true)[1]);
    }

    public function test_a_kept_signature_is_used_again_by_its_owner_only(): void
    {
        $this->seed(CoreSeeder::class);
        [$admin, $treasurer] = [$this->person('admin'), $this->person('treasurer')];
        $url = fn ($m) => "/api/papers/accounting?from=2026-0$m-01&to=2026-0$m-28";
        $rest = ['place' => 'approved', 'agree' => true];
        $this->actingAs($admin)->getJson('/api/my-signature')->assertOk()->assertJson(['image' => null]);
        $this->postJson($url(1), ['saved' => true] + $rest)->assertJsonValidationErrors('image');
        $this->postJson($url(1), $rest)->assertJsonValidationErrors('image');
        // not kept unless asked
        $this->postJson($url(1), ['image' => $this->drawing(), 'keep' => false] + $rest)->assertOk();
        $this->getJson('/api/my-signature')->assertJson(['image' => null]);
        $this->postJson($url(1), ['image' => $this->drawing(), 'keep' => true] + $rest)->assertOk();
        $kept = $this->getJson('/api/my-signature')->json('image');
        $this->assertSame($this->drawing(), $kept);
        $this->assertStringNotContainsString(substr($kept, 30, 40), \Illuminate\Support\Facades\DB::table('own_signatures')->value('image'));   // encrypted
        // the next report takes it, but reading and agreeing is asked each time
        $this->postJson($url(2), ['saved' => true, 'place' => 'approved'])->assertJsonValidationErrors('agree');
        $this->postJson($url(2), ['saved' => true] + $rest)->assertOk();
        $this->assertSame($kept, $this->getJson($url(2))->json('signed.0.image'));
        $this->actingAs($treasurer)->getJson('/api/my-signature')->assertJson(['image' => null]);
        $this->postJson($url(2), ['saved' => true] + $rest)->assertJsonValidationErrors('image');
        // deleting it leaves what was signed
        $this->actingAs($admin)->deleteJson('/api/my-signature')->assertOk();
        $this->getJson('/api/my-signature')->assertJson(['image' => null]);
        $this->assertSame($kept, $this->getJson($url(2))->json('signed.0.image'));
    }
}
