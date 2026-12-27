<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\AuditEntry;
use App\Models\Contribution;
use App\Models\DeletedRecord;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\Resource;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecordTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 100;

    private function person(string $role = 'member', array $more = []): User
    {
        return User::create($more + ['name' => ucfirst($role), 'phone' => '+255712000'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member'])->fresh();
    }

    public function test_every_kind_of_record_can_be_listed_and_only_by_an_administrator(): void
    {
        $this->seed(CoreSeeder::class);
        $this->actingAs($this->person('treasurer'))->getJson('/api/records')->assertForbidden();
        $this->actingAs($this->person('admin'));
        foreach ($this->getJson('/api/records')->assertOk()->json('types') as $type) {
            $this->getJson("/api/records/{$type['key']}?q=a%25_")->assertOk();
        }
        $this->getJson('/api/records/audit_entries')->assertNotFound();
        $this->getJson('/api/records/growth_checks')->assertNotFound();
        $this->getJson('/api/records-history')->assertOk();
    }

    public function test_a_member_is_corrected_suspended_deleted_and_put_back(): void
    {
        $this->seed(CoreSeeder::class);
        [$admin, $asha] = [$this->person('admin'), $this->person('member', ['name' => 'Asha', 'department_id' => Department::first()->id])];
        $day = Activity::create(['title_sw' => 'Ibada', 'title_en' => 'Service', 'starts_on' => '2026-01-01']);
        $day->people()->attach($asha->id, ['attended' => true]);
        $gift = Contribution::create(['user_id' => $asha->id, 'payer_name' => 'Asha', 'fund_id' => Fund::first()->id, 'amount' => 5000, 'method' => 'Cash', 'paid_on' => '2026-01-01', 'status' => 'confirmed']);
        $values = ['name' => 'Asha Juma', 'phone' => '0755 111 222', 'email' => null, 'region' => 'Mbeya', 'church' => null, 'department_id' => null, 'joined_on' => null];
        $url = "/api/records/users/{$asha->id}";
        $this->actingAs($admin)->putJson($url, ['values' => $values])->assertJsonValidationErrors('reason');
        $this->putJson($url, ['reason' => 'x', 'values' => ['role' => 'admin'] + $values])->assertJsonValidationErrors('values');
        $this->putJson($url, ['reason' => 'Jina lilikosewa', 'values' => $values])->assertOk();
        $this->assertSame(['Asha Juma', '+255755111222', 'member'], array_values($asha->fresh()->only(['name', 'phone', 'role'])));
        $this->assertSame(['Asha', 'Asha Juma'], AuditEntry::latest('id')->first()->details['name']);
        $this->postJson("$url/switch", ['on' => false, 'reason' => 'x'])->assertOk();
        $this->assertSame('suspended', $asha->fresh()->status);
        $this->postJson("$url/switch", ['on' => true, 'reason' => 'x'])->assertOk();

        $this->deleteJson("/api/records/users/{$admin->id}", ['reason' => 'x'])->assertStatus(409);
        $this->deleteJson($url, ['reason' => 'Aliomba'])->assertOk();
        $this->assertNull($asha->fresh());
        $this->assertSame([0, null], [$day->people()->count(), $gift->fresh()->user_id]);
        $bin = DeletedRecord::first();
        $this->assertStringNotContainsString('Asha Juma', $bin->data);   // kept encrypted
        $this->assertStringNotContainsString('eyJ', $this->getJson('/api/records-bin')->assertOk()->getContent());
        $this->postJson("/api/records-bin/{$bin->id}")->assertOk();
        $this->assertSame(['Asha Juma', 1, $asha->id], [$asha->fresh()->name, $day->people()->count(), $gift->fresh()->user_id]);
        // the number was taken while it was away
        $this->deleteJson($url, ['reason' => 'x'])->assertOk();
        $this->person('member', ['phone' => '+255755111222']);
        $this->postJson('/api/records-bin/'.DeletedRecord::first()->id)->assertStatus(409);
        $this->assertSame(1, DeletedRecord::count());
        $this->travel(31)->days();
        $this->getJson('/api/records')->assertOk()->assertJsonPath('bin', 0);
    }

    public function test_money_and_used_records_are_protected(): void
    {
        $this->seed(CoreSeeder::class);
        $this->actingAs($this->person('admin'));
        $fund = Fund::first();
        $gift = Contribution::create(['payer_name' => 'X', 'fund_id' => $fund->id, 'amount' => 5000, 'method' => 'Cash', 'paid_on' => '2026-01-01', 'status' => 'confirmed']);
        Expense::create(['department_id' => Department::first()->id, 'fund_id' => $fund->id, 'description' => 'x', 'amount' => 4000, 'requested_on' => '2026-01-02', 'paid_on' => '2026-01-02', 'status' => 'paid']);
        $this->deleteJson("/api/records/contributions/{$gift->id}")->assertJsonValidationErrors('reason');
        $this->deleteJson("/api/records/contributions/{$gift->id}", ['reason' => 'x'])->assertStatus(409);   // already spent
        $this->postJson("/api/records/contributions/{$gift->id}/switch", ['on' => false, 'reason' => 'x'])->assertStatus(409);
        $this->assertSame('confirmed', $gift->fresh()->status);
        $this->deleteJson("/api/records/funds/{$fund->id}")->assertStatus(409);   // still used
        $this->postJson("/api/records/funds/{$fund->id}/switch", ['on' => false])->assertOk();
        $this->assertFalse($fund->fresh()->is_open);
        $this->assertSame(0, DeletedRecord::count());

        $video = Resource::create(['title' => 'Somo', 'kind' => 'video', 'url' => 'https://youtu.be/abcdefghijk']);
        $this->postJson("/api/records/resources/{$video->id}/switch", ['on' => false])->assertOk();
        $this->assertNull(Resource::find($video->id));
        $this->assertStringNotContainsString('Somo', $this->getJson('/api/library')->assertOk()->getContent());
        $this->getJson('/api/records/resources')->assertJsonPath('rows.0.on', false);
        $this->postJson("/api/records/resources/{$video->id}/switch", ['on' => true])->assertOk();
        $this->assertNotNull(Resource::find($video->id));
    }

    public function test_two_gifts_of_one_person_are_told_apart_and_a_waiting_one_can_be_withdrawn(): void
    {
        $this->seed(CoreSeeder::class);
        $admin = $this->person('admin');
        $new = ['fund_id' => Fund::first()->id, 'amount' => 1000000, 'method' => 'Bank', 'paid_on' => now()->toDateString()];
        $this->actingAs($admin)->postJson('/api/contributions', $new + ['reference' => 'CF369'])->assertOk()->assertJsonPath('state.pending_contributions.0.mine', true);
        $waiting = Contribution::first();
        $gift = Contribution::create($new + ['payer_name' => 'Balete', 'status' => 'confirmed', 'receipt_no' => 'KDTC-00002']);
        $rows = collect($this->getJson('/api/records/contributions')->assertOk()->json('rows'))->keyBy('id');
        $this->assertSame([$admin->name, 'Balete'], [$rows[$waiting->id]['title'], $rows[$gift->id]['title']]);
        $this->assertContains('pending', $rows[$waiting->id]['sub']);
        $this->getJson('/api/records/contributions?q='.urlencode($admin->name))->assertOk()->assertJsonPath('rows.0.id', $waiting->id);
        $this->deleteJson("/api/records/contributions/{$gift->id}", ['reason' => 'x'])->assertOk();
        $this->assertSame('Balete, TZS 1,000,000, KDTC-00002', DeletedRecord::first()->title);
        $this->actingAs($this->person('member'))->postJson("/api/contributions/{$waiting->id}/withdraw")->assertForbidden();
        $this->actingAs($admin)->postJson("/api/contributions/{$waiting->id}/withdraw")->assertOk()->assertJsonCount(0, 'state.pending_contributions');
        $this->assertDatabaseHas('audit_entries', ['action' => 'Withdrew own waiting contribution', 'subject' => 'TZS 1,000,000, Bank CF369']);
    }

    public function test_a_library_picture_is_made_in_two_languages_and_can_be_replaced(): void
    {
        $image = imagecreatetruecolor(8, 8);
        $jpeg = function (int $red) use ($image) { imagefill($image, 0, 0, imagecolorallocate($image, $red, 0, 0)); ob_start(); imagejpeg($image); return base64_encode(ob_get_clean()); };
        [$sw, $en] = [$jpeg(10), $jpeg(240)];
        $x = Resource::create(['title' => 'Neema', 'kind' => 'link', 'url' => 'https://example.org/a']);
        $s = \App\Models\MediaSeries::create(['title' => 'Baraka']);
        $body = ['sw' => "data:image/jpeg;base64,$sw", 'en' => "data:image/jpeg;base64,$en", 'poster' => ['scene' => 'cup', 'sw' => 'Neema', 'en' => 'Grace', 'sub_sw' => '', 'sub_en' => '']];
        $this->actingAs($this->person('member'))->putJson("/api/library/{$x->id}/poster", $body)->assertForbidden();
        $this->putJson("/api/library/series/{$s->id}/poster", $body)->assertForbidden();
        $this->actingAs($this->person('admin'))->putJson("/api/library/{$x->id}/poster", ['sw' => 'data:text/html;base64,PGI+'] + $body)->assertJsonValidationErrors('sw');
        $this->putJson("/api/library/{$x->id}/poster", $body)->assertOk();
        $this->putJson("/api/library/series/{$s->id}/poster", $body)->assertOk();
        $row = $this->getJson('/api/library')->assertOk()->assertJsonPath('items.0.poster.en', 'Grace')->json('items.0');
        $this->assertSame(base64_decode($sw), $this->get($row['thumb'])->assertOk()->getContent());
        $this->assertSame(base64_decode($en), $this->get($row['thumb_en'])->assertOk()->getContent());
        auth()->logout();
        $seen = $this->getJson('/api/public/classes')->assertOk()->json('library.0');
        $this->assertSame(base64_decode($en), $this->get($seen['picture_en'])->assertOk()->getContent());
        $this->assertSame(base64_decode($en), $this->get($s->fresh()->pictureEn())->assertOk()->getContent());
        // one's own picture takes the place of both
        $this->actingAs(User::where('role', 'admin')->first())->putJson("/api/library/{$x->id}/poster", ['sw' => $body['en'], 'en' => null, 'poster' => null])->assertOk();
        $this->getJson('/api/library')->assertJsonPath('items.0.thumb_en', null)->assertJsonPath('items.0.poster', null);
    }

    public function test_the_history_of_actions_is_searched_by_administrators(): void
    {
        $admin = $this->person('admin', ['name' => 'Msimamizi Mmoja']);
        $this->actingAs($admin);
        \App\Models\AuditEntry::record('Approved member', 'Asha 100%');
        \App\Models\AuditEntry::record('Paid expense', 'Viti');
        \App\Models\AuditEntry::record('Downloaded analytics', '2026-01-01 - 2026-02-01 (overview, members)');
        $this->getJson('/api/audit')->assertOk()->assertJsonPath('rows.0.subject', '2026-01-01 - 2026-02-01')->assertJsonPath('rows.1.kind', 'money')->assertJsonPath('rows.2.kind', 'people')->assertJsonPath('more', false);
        $this->getJson('/api/audit?kind=money')->assertJsonCount(1, 'rows');
        $this->getJson('/api/audit?q='.urlencode('0%'))->assertJsonCount(1, 'rows');
        $this->getJson('/api/audit?q=mmoja')->assertJsonCount(3, 'rows');
        $this->getJson('/api/audit?q='.urlencode(mb_strtoupper(__('Paid expense', [], 'sw'))), ['X-Locale' => 'sw'])->assertJsonCount(1, 'rows');
        $this->actingAs($this->person('treasurer'))->getJson('/api/audit')->assertForbidden();
    }
}
