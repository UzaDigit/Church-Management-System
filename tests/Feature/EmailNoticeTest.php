<?php

namespace Tests\Feature;

use App\Models\Email;
use App\Models\Fund;
use App\Models\Notice;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmailNoticeTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 100;

    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CoreSeeder::class);
        $this->withHeader('X-Locale', 'en');
        Http::fake(fn () => ($a = array_shift($this->answers)) ? Http::response($a[1], $a[0]) : Http::response(['messageId' => 'x'], 201));
    }

    private function person(string $role, ?string $email = null, array $more = []): User
    {
        return User::create($more + ['name' => ucfirst($role).' '.$this->n, 'email' => $email, 'phone' => '+255711000'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
    }

    private function connect(): void { Setting::updateOrCreate(['key' => 'mail'], ['value' => ['key' => Crypt::encryptString('k'), 'from' => 'kdtc@kdtc.test', 'name' => 'KDTC']]); }

    private function gift(User $who, string $ref) { return $this->actingAs($who)->postJson('/api/contributions', ['fund_id' => Fund::first()->id, 'amount' => 50000, 'method' => 'M-Pesa', 'reference' => $ref, 'paid_on' => now()->toDateString()])->assertOk(); }

    private function to(): array { return Email::where('status', 'sent')->orderBy('id')->pluck('to')->all(); }

    public function test_office_and_members_are_told_in_the_app_and_by_email(): void
    {
        [$admin, $treasurer, $asha] = [$this->person('admin', 'admin@k.test'), $this->person('treasurer', 'treasurer@k.test'), $this->person('member', 'asha@k.test', ['name' => 'Asha <b>{{x}}'])];
        $this->gift($asha, 'AAA1');
        $this->assertSame(1, Notice::where('user_id', $admin->id)->count());   // in the app, though email is not connected
        Http::assertNothingSent();

        $this->connect();
        $this->gift($asha, 'AAA2');
        $this->assertEqualsCanonicalizing(['admin@k.test', 'treasurer@k.test'], $this->to());
        Http::assertSentCount(1);   // the same words go in one call
        Http::assertSent(fn ($r) => count($r['messageVersions']) === 2 && count($r['messageVersions'][0]['to']) === 1 && str_contains($r['subject'], '50,000') && ! str_contains($r['htmlContent'], '<b>{{x}}'));

        $this->actingAs($treasurer)->postJson('/api/contributions/'.\App\Models\Contribution::latest('id')->value('id').'/confirm')->assertOk();
        $this->assertSame('asha@k.test', Email::latest('id')->value('to'));

        // a new member, and two notices to one person in one email
        auth()->logout();
        $class = \App\Models\StudyClass::create(['name' => 'Darasa', 'teacher_id' => $treasurer->id, 'starts_on' => now()->toDateString()]);
        $this->postJson('/api/register', ['profession' => 'Mwalimu', 'children' => 0, 'district' => 'Ubungo', 'ward' => 'Sinza', 'street' => 'Sinza A', 'baptised' => 'yes', 'church_role' => 'sina', 'needs' => ['word'], 'free' => ['sunday'], 'heard' => 'friend', 'contact_name' => 'Mama', 'contact_phone' => '0755000999', 'saved' => 'yes', 'saved_when' => '2015', 'gender' => 'female', 'age_group' => '25-34', 'marital' => 'married', 'education' => 'degree', 'work' => 'business'] + ['name' => 'Mgeni', 'phone' => '0755123123', 'email' => 'mgeni@k.test', 'region' => 'Mbeya', 'church' => 'K', 'password' => 'secret-123', 'agree' => true, 'wants_class_id' => $class->id])->assertOk();
        $this->assertSame(['admin@k.test', 'member_new'], array_values(Email::latest('id')->first()->only(['to', 'event'])));
        $this->actingAs($admin)->putJson('/api/emails', ['on' => true, 'limit' => 250, 'events' => ['member_approved' => ['member'], 'class_joined' => ['member']]])->assertOk();
        $this->postJson('/api/members/'.User::where('name', 'Mgeni')->value('id').'/approve')->assertOk();
        $this->assertSame([1, 2], [Email::where('to', 'mgeni@k.test')->count(), count(Email::where('to', 'mgeni@k.test')->first()->items)]);
    }

    public function test_administrator_controls_who_and_how_many(): void
    {
        $this->connect();
        [$admin, $other, $treasurer, $asha] = [$this->person('admin', 'admin@k.test'), $this->person('admin', 'other@k.test'), $this->person('treasurer', 'treasurer@k.test'), $this->person('member', 'asha@k.test')];
        $this->actingAs($asha)->getJson('/api/emails')->assertForbidden();
        $this->actingAs($admin)->putJson('/api/emails', ['on' => true, 'limit' => 250, 'events' => ['contribution_new' => ['treasurer']]])->assertOk();
        $this->putJson('/api/emails', ['on' => true, 'limit' => 250, 'events' => ['nothing' => ['admin']]])->assertJsonValidationErrors('events');
        $this->putJson("/api/emails/{$other->id}", ['email_rule' => 'always'])->assertOk();
        $this->gift($asha, 'B1');
        $this->assertEqualsCanonicalizing(['treasurer@k.test', 'other@k.test'], $this->to());

        // never, and the person's own choice, which also stands above "always"
        $this->putJson("/api/emails/{$treasurer->id}", ['email_rule' => 'never'])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/emails/{$treasurer->id}", ['email_rule' => 'never'])->assertOk();
        $other->update(['wants_email' => false]);
        $this->gift($asha, 'B2');
        $this->assertCount(2, $this->to());

        // the daily limit: two are used, one more fits, the most important first
        $other->update(['wants_email' => true]);
        $treasurer->fresh()->update(['email_rule' => null]);
        $this->actingAs($admin)->putJson('/api/emails', ['on' => true, 'limit' => 3, 'events' => ['contribution_new' => ['treasurer']]])->assertOk();
        $this->gift($asha, 'B3');
        $this->assertSame([3, 1], [count($this->to()), Email::where('status', 'held')->count()]);
        $this->assertSame(1, Notice::where('user_id', $admin->id)->where('page', 'emails')->count());
        $this->actingAs($admin)->putJson('/api/emails', ['on' => true, 'limit' => 50, 'events' => ['contribution_new' => ['treasurer']]])->assertOk();
        $this->postJson('/api/emails/retry')->assertOk();
        $this->assertCount(4, $this->to());

        $this->putJson('/api/emails', ['on' => false, 'limit' => 50, 'events' => ['contribution_new' => ['treasurer']]])->assertOk();
        $this->gift($asha, 'B4');
        $this->assertCount(4, $this->to());
        $this->actingAs($admin)->getJson('/api/emails')->assertOk()->assertJsonPath('today', 4);
    }

    public function test_a_problem_with_email_never_stops_the_work_and_is_tried_again(): void
    {
        $this->connect();
        [$admin, $treasurer, $asha] = [$this->person('admin', 'admin@k.test'), $this->person('treasurer', 'treasurer@k.test'), $this->person('member')];
        $this->answers = [[503, ['message' => 'down']]];
        $this->gift($asha, 'C1');
        $this->assertSame(2, Email::where('status', 'failed')->count());
        $this->assertSame(1, Notice::where('page', 'emails')->count());
        $this->travel(6)->minutes();
        $this->gift($asha, 'C2');
        $this->assertSame([0, 4], [Email::where('status', 'failed')->count(), count($this->to())]);

        // one wrong address: the others still get theirs
        $this->answers = [[400, ['message' => 'bad address']], [400, ['message' => 'bad address']]];
        $this->gift($asha, 'C3');
        $this->assertSame([1, 5], [Email::where('status', 'failed')->count(), count($this->to())]);
        // already accepted before, so it counts as sent
        $this->answers = [[400, ['code' => 'duplicate_parameter', 'message' => 'seen']]];
        $this->gift($asha, 'C4');
        $this->assertCount(7, $this->to());

        // a prayer request's words stay in the app
        $this->actingAs($admin)->putJson('/api/emails', ['on' => true, 'limit' => 250, 'events' => ['prayer' => ['admin'], 'password' => ['admin']]])->assertOk();
        $this->actingAs($asha)->postJson('/api/prayers', ['body' => 'Siri yangu', 'visibility' => 'team'])->assertOk();
        $this->assertSame('prayer', Email::latest('id')->value('event'));
        Http::assertNotSent(fn ($r) => str_contains($r->body(), 'Siri yangu'));
        $this->actingAs($admin)->putJson('/api/password', ['current_password' => 'secret-123', 'password' => 'other-secret-1'])->assertOk();
        $this->assertSame('password', Email::latest('id')->value('event'));
    }
}
