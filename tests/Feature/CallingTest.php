<?php

namespace Tests\Feature;

use App\Models\CallingAssessment;
use App\Models\User;
use App\Services\CallingScore;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CallingTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 100;

    private function person(string $role = 'member', array $more = []): User
    {
        return User::create($more + ['name' => ucfirst($role), 'phone' => '+255711000'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member'])->fresh();
    }

    private function answers(array $high = []): array
    {
        return collect(config('calling.questions'))->map(fn ($q) => $high[$q['category']] ?? 2)->all();
    }

    public function test_scores_follow_the_specification(): void
    {
        $this->assertCount(21, config('calling.questions'));
        $this->assertSame(array_fill_keys(array_keys(config('calling.categories')), 3), array_count_values(array_column(config('calling.questions'), 'category')));
        $scores = (new CallingScore)->rank(['q13' => 5, 'q14' => 4, 'q15' => 4, 'q10' => 5, 'q11' => 5, 'q12' => 5, 'q1' => 1, 'q2' => 1, 'q3' => 1, 'q4' => 9]);
        $this->assertSame(['shepherd' => 100, 'teaching' => 87, 'apostolic' => 20], $scores);
        $this->assertSame(array_keys(config('calling.categories')), array_keys((new CallingScore)->rank($this->answers())));   // equal: fixed order
    }

    public function test_member_takes_it_and_leaders_see_only_what_they_should(): void
    {
        $this->seed(CoreSeeder::class);
        [$admin, $leader, $other] = [$this->person('admin'), $this->person('leader', ['department_id' => 4]), $this->person('leader', ['department_id' => 5])];
        $asha = $this->person('member', ['name' => 'Asha', 'department_id' => 4]);
        $form = ['answers' => $this->answers(['teaching' => 5, 'service' => 4]) + ['evil' => 5], 'heart' => ['youth', 'arts'], 'abilities' => ['tech'], 'experiences' => ['crisis']];

        $this->actingAs($asha)->postJson('/api/calling', ['answers' => ['q1' => 3]] + $form)->assertStatus(422);
        $this->postJson('/api/calling', ['heart' => ['youth', 'arts', 'family', 'healing']] + $form)->assertJsonValidationErrors('heart');
        $this->postJson('/api/calling', ['abilities' => ['flying']] + $form)->assertStatus(422);
        $this->postJson('/api/calling', ['experiences' => ['crisis', 'mentoring', 'renewal']] + $form)->assertJsonValidationErrors('experiences');
        $this->postJson('/api/calling', $form)->assertOk();
        $mine = $this->getJson('/api/calling')->assertJsonPath('mine.0.primary', 'teaching')->assertJsonPath('mine.0.secondary', 'service')->assertJsonPath('mine.0.scores.0', ['key' => 'teaching', 'percent' => 100])->assertJsonPath('mine.0.experiences', ['crisis']);
        $this->assertStringNotContainsString('raw_answers', $mine->getContent());
        $this->assertArrayNotHasKey('evil', CallingAssessment::first()->raw_answers);

        $this->getJson('/api/calling/members')->assertForbidden();
        $this->actingAs($this->person('treasurer'))->getJson('/api/calling/members')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/calling/members')->assertJsonCount(1, 'members')->assertJsonPath('members.0.result.experiences', ['crisis']);
        $this->actingAs($leader)->getJson('/api/calling/members')->assertJsonPath('members.0.name', 'Asha')->assertJsonMissingPath('members.0.result.experiences');
        $this->actingAs($other)->getJson('/api/calling/members')->assertJsonCount(0, 'members')->assertJsonMissing(['Asha']);
        $this->deleteJson('/api/calling/'.CallingAssessment::first()->id)->assertNotFound();

        // a second attempt is kept beside the first; leaders see the latest
        $this->travel(1)->days();
        $this->actingAs($asha)->postJson('/api/calling', ['answers' => $this->answers(['leadership' => 5])] + $form)->assertOk();
        $this->getJson('/api/calling')->assertJsonCount(2, 'mine')->assertJsonPath('mine.0.primary', 'leadership');
        $this->actingAs($admin)->getJson('/api/calling/members')->assertJsonCount(1, 'members')->assertJsonPath('members.0.result.primary', 'leadership');
        $this->actingAs($asha)->deleteJson('/api/calling/'.CallingAssessment::latest('id')->value('id'))->assertOk();
        $this->assertSame(1, CallingAssessment::count());
    }

    public function test_one_gift_opens_the_result_for_good(): void
    {
        $this->seed(CoreSeeder::class);
        [$admin, $treasurer, $asha, $early] = [$this->person('admin'), $this->person('treasurer'), $this->person('member', ['name' => 'Asha']), $this->person('member', ['name' => 'Early'])];
        $form = ['answers' => $this->answers(['shepherd' => 5]), 'heart' => ['youth'], 'abilities' => [], 'experiences' => ['crisis']];
        $this->actingAs($early)->postJson('/api/calling', $form)->assertOk();

        $this->putJson('/api/settings/calling', ['amount' => 5000, 'fund_id' => 1, 'how' => 'x'])->assertForbidden();
        $this->actingAs($admin)->putJson('/api/settings/calling', ['amount' => 5000])->assertJsonValidationErrors(['fund_id', 'how']);
        $this->putJson('/api/settings/calling', ['amount' => 5000, 'fund_id' => 1, 'how' => 'M-Pesa 0700, KDTC'])->assertOk();

        // finished before the gift was set: stays open
        $this->actingAs($early)->getJson('/api/calling')->assertJsonPath('mine.0.secondary', 'apostolic');

        $this->actingAs($asha)->postJson('/api/calling', $form)->assertOk();
        $locked = $this->getJson('/api/calling')->assertJsonPath('mine.0.locked', true)->assertJsonPath('mine.0.primary', 'shepherd')->assertJsonMissingPath('mine.0.scores')->assertJsonMissingPath('mine.0.secondary')
            ->assertJsonPath('gift.amount', 5000)->assertJsonMissingPath('categories.leadership.focus')->assertJsonPath('sample.result.primary', 'teaching');
        $id = $locked->json('mine.0.id');
        $this->get("/export/calling/$id.docx")->assertForbidden();
        $this->get('/export/calling-sample.docx')->assertOk();

        $pay = ['purpose' => 'calling', 'fund_id' => 2, 'amount' => 5000, 'method' => 'M-Pesa', 'reference' => 'ABC1', 'paid_on' => now()->toDateString()];
        $this->postJson('/api/contributions', ['amount' => 4999] + $pay)->assertJsonValidationErrors('amount');
        $this->postJson('/api/contributions', $pay)->assertOk();
        $this->postJson('/api/contributions', ['reference' => 'ABC2'] + $pay)->assertJsonValidationErrors('purpose');
        $this->getJson('/api/calling')->assertJsonPath('mine.0.locked', true)->assertJsonPath('gift.pending', true);
        $gift = \App\Models\Contribution::first();
        $this->assertSame(1, $gift->fund_id);
        $this->actingAs($admin)->getJson('/api/calling/members')->assertJsonPath('members.0.locked', true);
        $this->actingAs($treasurer)->postJson("/api/contributions/{$gift->id}/confirm")->assertOk();

        $this->actingAs($asha)->getJson('/api/calling')->assertJsonPath('mine.0.locked', false)->assertJsonPath('mine.0.scores.0.percent', 100);
        $this->postJson('/api/calling', $form)->assertOk();
        $this->getJson('/api/calling')->assertJsonPath('mine.0.locked', false);   // once is enough
        $path = $this->get("/export/calling/$id.docx?lang=en")->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $zip->open($path);
        $this->assertNotFalse(simplexml_load_string($zip->getFromName('word/document.xml')));
        $this->assertStringContainsString('Shepherd / Mercy', $zip->getFromName('word/document.xml'));
        $this->assertNotFalse(simplexml_load_string($zip->getFromName('word/numbering.xml')));
        $this->actingAs($early)->get("/export/calling/$id.docx")->assertNotFound();
        $this->get('/export/giftings.docx')->assertForbidden();
        $this->actingAs($admin)->get('/export/giftings.docx')->assertOk();
        $this->get('/export/giftings.docx?sample=1')->assertOk();
        $this->getJson('/api/calling/members?sample=1')->assertJsonCount(12, 'members');

        // an administrator can open it without a gift; the treasurer can record cash
        $juma = $this->person('member', ['name' => 'Juma']);
        $this->actingAs($juma)->postJson('/api/calling', $form)->assertOk();
        $this->postJson("/api/calling/open/{$juma->id}")->assertForbidden();
        $this->actingAs($admin)->postJson("/api/calling/open/{$juma->id}")->assertOk();
        $this->actingAs($juma->fresh())->getJson('/api/calling')->assertJsonPath('mine.0.locked', false);
        $neema = $this->person('member', ['name' => 'Neema']);
        $this->actingAs($treasurer)->postJson('/api/contributions/record', ['reference' => null, 'method' => 'Cash', 'user_id' => $neema->id] + $pay)->assertOk();
        $this->actingAs($neema)->getJson('/api/calling')->assertJsonPath('gift.open', true);
    }
}
