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

    public function test_calling_giftings_and_receipts_are_signed_too(): void
    {
        $this->seed(CoreSeeder::class);
        $this->withHeader('X-Locale', 'en');
        [$admin, $treasurer, $asha, $juma, $leader, $other] = array_map(fn ($r) => $this->person($r), ['admin', 'treasurer', 'member', 'member', 'leader', 'leader']);
        [$d1, $d2] = \App\Models\Department::orderBy('id')->limit(2)->pluck('id')->all();
        $asha->update(['name' => 'Asha Juma', 'department_id' => $d1]);
        $leader->update(['department_id' => $d1]);
        $other->update(['department_id' => $d2]);
        $fund = \App\Models\Fund::value('id');
        $sign = ['image' => $this->drawing(), 'agree' => true];
        \App\Models\Setting::updateOrCreate(['key' => 'calling'], ['value' => ['amount' => 100000, 'fund_id' => $fund, 'how' => 'x']]);
        $answers = collect(config('calling.questions'))->map(fn () => 3)->all();
        $this->actingAs($asha)->postJson('/api/calling', compact('answers') + ['heart' => [], 'abilities' => [], 'experiences' => []])->assertOk();
        $a = \App\Models\CallingAssessment::first();
        $url = "/api/papers/calling?id=$a->id";

        // the full result is still closed, so there is nothing to sign
        $this->postJson($url, $sign + ['place' => 'member'])->assertForbidden();
        $gift = Contribution::create(['user_id' => $asha->id, 'payer_name' => 'Asha', 'fund_id' => $fund, 'amount' => 100000, 'method' => 'Cash', 'paid_on' => '2026-12-01', 'status' => 'pending', 'purpose' => 'calling']);
        $this->getJson("/api/papers/receipt?id=$gift->id")->assertNotFound();
        $gift->update(['status' => 'confirmed', 'receipt_no' => 'KDTC-1']);
        $this->getJson('/api/papers/calling')->assertStatus(422);
        $this->postJson($url, $sign + ['place' => 'mentor'])->assertJsonValidationErrors('place');
        $this->postJson($url, $sign + ['place' => 'member'])->assertOk();
        $this->assertEqualsCanonicalizing([$admin->id, $leader->id], array_column($this->getJson($url)->json('others'), 'id'));
        $this->postJson("/api/papers/calling/ask?id=$a->id", ['user_id' => $other->id])->assertJsonValidationErrors('user_id');
        $this->postJson("/api/papers/calling/ask?id=$a->id", ['user_id' => $leader->id])->assertOk();
        $this->assertSame('giftings', Notice::where('user_id', $leader->id)->latest('id')->value('page'));

        foreach ([$juma, $other, $treasurer] as $stranger) {
            $this->actingAs($stranger)->getJson($url)->assertForbidden();
            $this->postJson($url, $sign + ['place' => 'mentor'])->assertForbidden();
        }
        $this->actingAs($leader)->postJson($url, $sign + ['place' => 'member'])->assertJsonValidationErrors('place');
        $this->postJson($url, $sign + ['place' => 'mentor'])->assertOk();
        $this->assertStringContainsString('signed your calling report', Notice::where('user_id', $asha->id)->latest('id')->value('text_en'));
        $this->actingAs($asha)->getJson('/api/calling')->assertJsonPath('mine.0.signed.0.name', 'Asha Juma')->assertJsonPath('mine.0.signed.1.place', 'mentor');
        $word = function (string $path) {
            $z = new \ZipArchive;
            $z->open($this->get($path)->assertOk()->baseResponse->getFile()->getPathname());

            return [$z->getFromName('word/document.xml'), $z->locateName('word/media/signature2.png') !== false, $z->locateName('word/media/signature1.png') !== false];
        };
        $this->assertSame([true, true], array_slice($word("/export/calling/$a->id.docx?lang=en"), 1));

        // the leaders' report: each scope is its own paper
        $this->getJson('/api/papers/giftings')->assertForbidden();
        $this->actingAs($leader)->postJson('/api/papers/giftings', $sign + ['place' => 'prepared'])->assertOk();
        $this->assertTrue($word('/export/giftings.docx?lang=en')[2]);
        $this->actingAs($admin)->getJson('/api/papers/giftings')->assertJsonCount(0, 'signed');
        $this->actingAs($other)->getJson('/api/papers/giftings')->assertJsonCount(0, 'signed')->assertJsonCount(0, 'others');

        // a receipt: whoever keeps the books signs, the giver sees it
        $r = "/api/papers/receipt?id=$gift->id";
        $this->actingAs($treasurer)->postJson($r, $sign + ['place' => 'received'])->assertOk();
        $this->actingAs($asha)->getJson($r)->assertOk()->assertJsonPath('can', false)->assertJsonPath('signed.0.role_en', 'Received by (Treasurer)')->assertJsonCount(0, 'others');
        $this->postJson($r, $sign + ['place' => 'received'])->assertForbidden();
        $this->actingAs($juma)->getJson($r)->assertForbidden();

        $gift->update(['user_id' => $treasurer->id]);   // nobody signs the receipt of their own gift
        $this->actingAs($treasurer)->getJson($r)->assertJsonPath('can', false);
        $this->postJson($r, $sign + ['place' => 'received'])->assertForbidden();

        // deleting the result takes its signatures with it
        $this->actingAs($asha)->deleteJson("/api/calling/$a->id")->assertOk();
        $this->assertSame(0, PaperSignature::where('kind', 'calling')->count());
    }
}
