<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\PrayerRequest;
use App\Models\Project;
use App\Models\Testimony;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MembershipTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CoreSeeder::class);
        $this->withHeader('X-Locale', 'en');
    }

    private function person(string $role = 'member', array $more = []): User
    {
        return User::create($more + ['name' => ucfirst($role).' Person', 'phone' => '+255711000'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member'])->fresh();
    }

    private function give(User $u, int $amount = 5000, array $more = [])
    {
        return $this->actingAs($u)->postJson('/api/contributions', $more + ['fund_id' => Fund::first()->id, 'amount' => $amount, 'method' => 'M-Pesa', 'reference' => 'ref'.$this->n++, 'paid_on' => now()->toDateString()]);
    }

    public function test_a_visitor_sees_only_the_public_page(): void
    {
        $this->person('admin');
        $state = $this->getJson('/api/state')->assertOk()->json('state');
        $this->assertNull($state['me']);
        $this->assertSame(['build', 'demo', 'test_site', 'can_reset', 'public', 'me'], array_keys($state));
        $this->assertStringNotContainsString('+255711', json_encode($state));
        foreach (['members', 'contributions', 'testimonies'] as $url) {
            $this->postJson("/api/{$url}", [])->assertUnauthorized();
        }
        $this->get('/export/members.csv')->assertRedirect('/login');
    }

    public function test_registration_waits_for_approval(): void
    {
        $form = ['name' => 'Asha', 'phone' => '0712 345 678', 'region' => 'Mbeya', 'church' => 'X', 'password' => 'my-password', 'agree' => true, 'role' => 'admin', 'status' => 'active'];
        $this->postJson('/api/register', ['profession' => 'Mwalimu', 'children' => 0, 'district' => 'Ubungo', 'ward' => 'Sinza', 'street' => 'Sinza A', 'baptised' => 'yes', 'church_role' => 'sina', 'needs' => ['word'], 'free' => ['sunday'], 'heard' => 'friend', 'contact_name' => 'Mama', 'contact_phone' => '0755000999', 'saved' => 'yes', 'saved_when' => '2015', 'gender' => 'female', 'age_group' => '25-34', 'marital' => 'married', 'education' => 'degree', 'work' => 'business'] + $form)->assertOk()->assertJsonPath('state.me.status', 'pending')->assertJsonPath('state.me.role', 'member')->assertJsonMissingPath('state.testimonies');
        $asha = User::where('phone', '+255712345678')->firstOrFail();
        $this->give($asha)->assertForbidden();
        $this->actingAs($this->person('admin'))->postJson("/api/members/{$asha->id}/approve")->assertOk();
        $this->give($asha->fresh())->assertOk();
        auth()->logout();
        $this->postJson('/api/register', ['profession' => 'Mwalimu', 'children' => 0, 'district' => 'Ubungo', 'ward' => 'Sinza', 'street' => 'Sinza A', 'baptised' => 'yes', 'church_role' => 'sina', 'needs' => ['word'], 'free' => ['sunday'], 'heard' => 'friend', 'contact_name' => 'Mama', 'contact_phone' => '0755000999', 'saved' => 'yes', 'saved_when' => '2015', 'gender' => 'female', 'age_group' => '25-34', 'marital' => 'married', 'education' => 'degree', 'work' => 'business'] + $form)->assertJsonValidationErrors('phone');
    }

    public function test_login_checks_password_and_suspension(): void
    {
        $u = $this->person();
        $this->postJson('/api/login', ['phone' => $u->phone, 'password' => 'wrong'])->assertJsonValidationErrors('password');
        $this->postJson('/api/login', ['phone' => str_replace('+255', '0', $u->phone), 'password' => 'secret-123'])->assertOk()->assertJsonPath('state.me.id', $u->id);
        auth()->logout();
        $u->update(['status' => 'suspended']);
        $this->postJson('/api/login', ['phone' => $u->phone, 'password' => 'secret-123'])->assertJsonValidationErrors('phone');
        $this->assertGuest();
        for ($i = 0; $i < 10; $i++) {
            $last = $this->postJson('/api/login', ['phone' => $u->phone, 'password' => 'wrong']);
        }
        $last->assertStatus(429);
    }

    public function test_demo_login_is_off_by_default(): void
    {
        $this->person('admin');
        $this->postJson('/api/demo', ['role' => 'admin'])->assertNotFound();
    }

    public function test_treasurer_confirms_and_money_adds_up(): void
    {
        $member = $this->person();
        $treasurer = $this->person('treasurer');
        $admin = $this->person('admin');
        $this->give($member, 5000, ['reference' => 'abc1'])->assertOk();
        $this->give($member, 5000, ['reference' => 'ABC1'])->assertJsonValidationErrors('reference');
        $c = Contribution::first();
        $this->actingAs($member)->postJson("/api/contributions/{$c->id}/confirm")->assertForbidden();
        $this->actingAs($admin)->postJson("/api/contributions/{$c->id}/confirm")->assertForbidden(); // a treasurer exists
        $this->actingAs($treasurer)->postJson("/api/contributions/{$c->id}/confirm")->assertOk();
        $this->actingAs($treasurer)->postJson("/api/contributions/{$c->id}/confirm")->assertStatus(409);
        $this->assertSame('KDTC-00001', $c->fresh()->receipt_no);
        $this->assertSame(5000, Fund::first()->balance());

        $this->give($treasurer)->assertOk();
        $own = Contribution::latest('id')->first();
        $this->actingAs($treasurer)->postJson("/api/contributions/{$own->id}/confirm")->assertForbidden();
        $this->actingAs($treasurer)->postJson('/api/contributions/record', ['payer_name' => 'Sadaka', 'fund_id' => Fund::first()->id, 'amount' => 7000, 'method' => 'Cash', 'paid_on' => now()->toDateString()])->assertOk();
        $this->assertSame(12000, Fund::first()->balance());
        $this->actingAs($treasurer)->getJson('/api/contributions?q=sadaka')->assertOk()->assertJsonPath('total', 1);
        $this->actingAs($member)->getJson('/api/contributions')->assertForbidden();
    }

    public function test_expense_needs_two_people_and_enough_money(): void
    {
        $dept = Department::first();
        $leader = $this->person('leader', ['department_id' => $dept->id]);
        $admin = $this->person('admin');
        $treasurer = $this->person('treasurer');
        $form = ['description' => 'Chairs', 'amount' => 9000, 'project_id' => Project::where('nature', 'operations')->value('id'), 'department_id' => $dept->id];
        $this->actingAs($this->person())->postJson('/api/expenses', $form)->assertForbidden();
        $this->actingAs($leader)->postJson('/api/expenses', ['department_id' => $dept->id + 1] + $form)->assertForbidden();
        $this->actingAs($leader)->postJson('/api/expenses', $form)->assertOk();
        $e = Expense::first();
        foreach ([$leader, $treasurer] as $u) {
            $this->actingAs($u)->postJson("/api/expenses/{$e->id}/approve")->assertForbidden();
        }
        $this->actingAs($admin)->postJson("/api/expenses/{$e->id}/approve")->assertOk();
        $this->actingAs($admin)->postJson("/api/expenses/{$e->id}/pay")->assertForbidden();
        $this->actingAs($treasurer)->postJson("/api/expenses/{$e->id}/pay")->assertStatus(409);
        $this->actingAs($treasurer)->postJson('/api/contributions/record', ['payer_name' => 'Gift', 'fund_id' => Fund::first()->id, 'amount' => 10000, 'method' => 'Cash', 'paid_on' => now()->toDateString()])->assertOk();
        $this->actingAs($treasurer)->postJson("/api/expenses/{$e->id}/pay")->assertOk()->assertJsonPath('state.reports.spent', 9000);
        $this->assertSame(1000, Fund::first()->balance());
        $this->actingAs($treasurer)->postJson('/api/contributions/'.Contribution::first()->id.'/void')->assertStatus(409);

        $this->actingAs($admin)->postJson('/api/expenses', $form)->assertOk();
        $own = Expense::latest('id')->first();
        $this->actingAs($admin)->postJson("/api/expenses/{$own->id}/approve")->assertForbidden();
        $this->actingAs($treasurer)->postJson("/api/expenses/{$own->id}/approve")->assertOk();
    }

    public function test_testimony_needs_approval_and_consent_before_it_is_public(): void
    {
        $member = $this->person('member', ['name' => 'Eng. Juma Hamisi']);
        $admin = $this->person('admin');
        $form = ['title' => 'Healed', 'body' => str_repeat('Mungu ni mwema sana. ', 10), 'category' => 'healing', 'name_display' => 'first', 'public_consent' => true];
        $public = fn () => $this->getJson('/api/state')->json('state.public.testimonies');
        $this->actingAs($member)->postJson('/api/testimonies', $form + ['status' => 'approved', 'on_public_page' => true])->assertOk();
        $this->assertSame([], $public());
        $this->postJson('/api/testimonies', ['body' => 'Asante Yesu'] + $form)->assertJsonValidationErrors('body');
        $this->postJson('/api/testimonies', ['body' => str_repeat('neno ', 121)] + $form)->assertJsonValidationErrors('body');
        $x = Testimony::first();
        $this->actingAs($member)->postJson("/api/testimonies/{$x->id}/approve")->assertForbidden();
        $this->actingAs($admin)->postJson("/api/testimonies/{$x->id}/approve")->assertOk();
        $this->assertSame('Juma', $public()[0]['name']);
        $this->actingAs($member)->putJson("/api/testimonies/{$x->id}", ['name_display' => 'anonymous', 'public_consent' => false] + $form)->assertOk();
        $this->assertSame([], $public());
        $this->actingAs($admin)->postJson("/api/testimonies/{$x->id}/approve")->assertOk();
        $this->assertSame([], $public());
        $this->actingAs($admin)->postJson("/api/testimonies/{$x->id}/publish", ['show' => true])->assertStatus(409);
        $seen = $this->actingAs($this->person())->getJson('/api/state')->json('state.testimonies.0');
        $this->assertNull($seen['name']);
        $this->assertStringNotContainsString('Juma', json_encode($seen));
    }

    public function test_team_prayers_stay_with_the_prayer_team(): void
    {
        PrayerRequest::create(['user_id' => $this->person()->id, 'body' => 'private', 'visibility' => 'team']);
        $prayer = Department::where('kind', 'prayer')->value('id');
        $count = fn (User $u) => count($this->actingAs($u)->getJson('/api/state')->json('state.prayers'));
        $this->assertSame(0, $count($this->person()));
        $this->assertSame(0, $count($this->person('member', ['department_id' => $prayer])));
        $this->assertSame(1, $count($this->person('member', ['department_id' => $prayer, 'position' => 'assistant'])));
        $this->assertSame(1, $count($this->person('admin')));
    }

    public function test_a_member_state_holds_no_one_elses_details(): void
    {
        $other = $this->person('member', ['phone' => '+255799999999', 'church' => 'SecretChurch']);
        $this->give($other, 987654);
        $json = $this->actingAs($this->person())->getJson('/api/state')->getContent();
        foreach (['799999999', 'SecretChurch', '987654'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $this->actingAs($this->person('leader'))->getJson('/api/state')->assertJsonMissingPath('state.members')->assertJsonMissingPath('state.reports');
    }

    public function test_only_administrators_manage_members(): void
    {
        $admin = $this->person('admin');
        $u = $this->person();
        $form = ['department_id' => null, 'position' => 'member', 'role' => 'admin', 'weeks_completed' => 3, 'status' => 'active'];
        foreach (['member', 'leader', 'treasurer'] as $role) {
            $this->actingAs($this->person($role))->putJson("/api/members/{$u->id}", $form)->assertForbidden();
        }
        $this->actingAs($admin)->putJson("/api/members/{$admin->id}", ['role' => 'member'] + $form)->assertJsonValidationErrors('role');
        $password = $this->actingAs($admin)->postJson("/api/members/{$u->id}/reset-password")->assertOk()->json('temporary_password');
        auth()->logout();
        $this->postJson('/api/login', ['phone' => $u->phone, 'password' => $password])->assertOk()->assertJsonPath('state.me.must_change_password', true)->assertJsonMissingPath('state.testimonies');
        $this->give($u->fresh())->assertForbidden();
        $this->putJson('/api/password', ['current_password' => $password, 'password' => 'brand-new-1'])->assertOk()->assertJsonPath('state.me.must_change_password', false);
    }

    public function test_leadership_categories_and_their_permissions(): void
    {
        [$admin, $asha, $juma] = [$this->person('admin'), $this->person('member', ['name' => 'Asha']), $this->person('member', ['name' => 'Juma'])];
        $this->actingAs($asha)->getJson('/api/leadership')->assertForbidden();
        $this->actingAs($admin)->postJson('/api/leadership', ['name_sw' => 'Katibu', 'permissions' => ['members', 'fly']])->assertStatus(422);
        $this->postJson('/api/leadership', ['name_sw' => 'Katibu', 'permissions' => ['members', 'testimonies', 'announce', 'activities_all', 'expenses_approve']])->assertOk();
        $list = $this->getJson('/api/leadership')->assertJsonCount(5, 'categories')->json('categories');
        $id = $list[4]['id'];
        $this->putJson("/api/leadership/{$list[0]['id']}", ['name_sw' => 'X', 'permissions' => []])->assertForbidden();   // administrator
        // every category can be renamed, also this one; it keeps its rights, and two cannot share a name
        $this->putJson("/api/leadership/{$list[0]['id']}/name", ['name_sw' => 'Msimamizi wa mfumo', 'name_en' => 'System manager'])->assertOk();
        $me = $this->getJson('/api/state')->json('state.me');
        $this->assertSame(['System manager', true], [$me['role_name_en'], $me['can']['admin']]);
        $this->putJson("/api/leadership/{$list[0]['id']}/name", ['name_sw' => 'mhazini'])->assertJsonValidationErrors('name_sw');
        $this->deleteJson("/api/leadership/{$list[1]['id']}")->assertForbidden();                                          // built in

        $form = ['leadership_id' => $id, 'department_id' => null, 'position' => 'member'];
        $this->putJson("/api/members/{$admin->id}/leadership", $form)->assertJsonValidationErrors('leadership_id');
        $this->putJson("/api/members/{$asha->id}/leadership", $form)->assertOk();
        $this->deleteJson("/api/leadership/$id")->assertStatus(409);
        $this->assertDatabaseHas('notices', ['user_id' => $asha->id, 'text_sw' => 'Umeteuliwa kuwa: Katibu. Jaza wasifu wako wa umma.']);

        $asha = $asha->fresh();
        $me = $this->actingAs($asha)->getJson('/api/state')->assertJsonPath('state.me.title_sw', 'Katibu')->assertJsonPath('state.me.can.members', true)->assertJsonPath('state.me.can.admin', false)
            ->assertJsonPath('state.me.can.seeFinance', false)->assertJsonPath('state.me.can.activities', true)->assertJsonMissingPath('state.reports')->assertJsonMissingPath('state.audit');
        $this->postJson('/api/announcements', ['title' => 'T', 'body' => 'B'])->assertOk();
        $this->getJson('/api/statement?type=year&year=2026&number=1')->assertForbidden();
        $this->getJson('/api/leadership')->assertForbidden();
        $this->putJson("/api/members/{$asha->id}/leadership", ['leadership_id' => $list[0]['id']] + $form)->assertForbidden();

        // manages ordinary members, but cannot raise anyone or reach a leader's account
        $member = ['department_id' => 1, 'position' => 'member', 'weeks_completed' => 2, 'status' => 'active'];
        $this->putJson("/api/members/{$juma->id}", $member + ['role' => 'admin', 'leadership_id' => $id])->assertOk();
        $this->assertSame(['member', null, 1], [$juma->fresh()->role, $juma->fresh()->leadership_id, $juma->fresh()->department_id]);
        $this->postJson("/api/members/{$admin->id}/reset-password")->assertForbidden();
        $this->putJson("/api/members/{$asha->id}", $member)->assertForbidden();
        $this->postJson('/api/members', ['name' => 'New', 'phone' => '0755000111', 'role' => 'admin'] + $member)->assertOk();
        $this->assertSame('member', User::where('name', 'New')->value('role'));

        // saving the member form as an administrator keeps the category
        $this->actingAs($admin)->putJson("/api/members/{$asha->id}", $member)->assertOk();
        $this->assertSame($id, $asha->fresh()->leadership_id);

        // approves a department's request, never their own; administrators keep the money work until someone has it
        $leader = $this->person('leader', ['department_id' => 1]);
        $ask = ['description' => 'x', 'amount' => 1000, 'project_id' => \App\Models\Project::first()->id, 'department_id' => 1];
        $this->actingAs($leader)->postJson('/api/expenses', $ask)->assertOk();
        $this->actingAs($asha->fresh())->postJson('/api/expenses', $ask)->assertOk();
        [$theirs, $own] = \App\Models\Expense::orderBy('id')->pluck('id')->all();
        $this->postJson("/api/expenses/$own/approve")->assertForbidden();
        $this->postJson("/api/expenses/$theirs/approve")->assertOk();
        $this->assertTrue($admin->fresh()->handlesFinance());
        $this->actingAs($admin)->putJson("/api/leadership/$id", ['name_sw' => 'Katibu', 'permissions' => ['finance_handle']])->assertOk();
        $this->assertFalse($admin->fresh()->handlesFinance());
        $this->assertTrue($asha->fresh()->seesFinance());
        $this->assertFalse($asha->fresh()->may('members'));

        $this->putJson("/api/members/{$asha->id}/leadership", ['leadership_id' => null, 'department_id' => null, 'position' => 'member'])->assertOk();
        $this->assertNull($asha->fresh()->leadership());
        $this->deleteJson("/api/leadership/$id")->assertOk();
    }

    public function test_calendar_is_filled_for_a_year_and_events_can_be_edited(): void
    {
        [$admin, $member] = [$this->person('admin'), $this->person()];
        $list = collect($this->actingAs($admin)->getJson('/api/state')->json('state.activities'));
        $weekly = $list->where('weekly', true);
        $this->assertGreaterThan(now()->addMonths(11)->toDateString(), $weekly->max('starts_on'));
        $month = $list->firstWhere('month_only', true);
        $row = ['title' => $month['title_sw'], 'details' => $month['details_sw'], 'department_id' => $month['department_id'], 'is_public' => true];
        $day = now()->addDays(40)->toDateString();
        $this->putJson("/api/activities/{$month['id']}", $row + ['starts_on' => $day, 'ends_on' => now()->addDays(39)->toDateString()])->assertJsonValidationErrors('ends_on');
        $this->putJson("/api/activities/{$month['id']}", $row + ['starts_on' => $day, 'ends_on' => now()->addDays(42)->toDateString(), 'month_only' => false, 'start_time' => '09:00'])->assertOk();
        $saved = \App\Models\Activity::find($month['id']);
        $this->assertSame([$day, false, $month['title_en']], [$saved->starts_on, $saved->month_only, $saved->title_en]);
        $w = $weekly->last();
        $this->putJson("/api/activities/{$w['id']}", ['title' => 'Mpya', 'starts_on' => $day, 'department_id' => $w['department_id']])->assertOk();
        $this->assertSame([$w['starts_on'], 'Mpya'], [\App\Models\Activity::find($w['id'])->starts_on, \App\Models\Activity::find($w['id'])->title_sw]);
        $this->actingAs($member)->putJson("/api/activities/{$month['id']}", $row + ['starts_on' => $day])->assertForbidden();
    }

    public function test_activities_attendance_and_weekly_schedule(): void
    {
        $leader = $this->person('leader', ['department_id' => Department::whereNull('kind')->value('id')]);
        $list = $this->actingAs($leader)->getJson('/api/state')->json('state.activities');
        $weekly = collect($list)->where('month_only', false);
        $this->assertCount(106, $weekly);
        $id = $weekly->first()['id'];
        $this->postJson("/api/activities/{$id}/going", ['going' => true])->assertOk();
        $this->postJson("/api/activities/{$id}/attendance", ['ids' => [$leader->id]])->assertForbidden();
        $admin = $this->person('admin');
        $this->actingAs($admin)->postJson("/api/activities/{$id}/attendance", ['ids' => [$leader->id]])->assertOk();
        $this->actingAs($leader)->getJson('/api/state')->assertJsonPath('state.my_attendance', 1);
        $this->actingAs($admin)->deleteJson("/api/activities/{$id}")->assertOk();
        cache()->flush();
        $after = collect($this->getJson('/api/state')->json('state.activities'))->where('month_only', false);
        $this->assertCount(105, $after);
        $session = \App\Models\WeeklySession::where('weekday', 4)->first();
        $this->putJson("/api/weekly/{$session->id}", ['start_time' => '20:00'] + $session->only(['weekday', 'title_sw', 'title_en', 'place_sw', 'place_en']))->assertOk();
        $this->getJson('/api/public/programmes')->assertJsonPath('weekly.1.start_time', '20:00');
    }

    public function test_deleting_an_account_keeps_the_money_record(): void
    {
        $u = $this->person();
        $this->give($u, 4000);
        $this->actingAs($u)->deleteJson('/api/account', ['current_password' => 'nope'])->assertJsonValidationErrors('current_password');
        $this->actingAs($u)->deleteJson('/api/account', ['current_password' => 'secret-123'])->assertOk()->assertJsonPath('state.me', null);
        $this->assertDatabaseMissing('users', ['id' => $u->id]);
        $this->assertDatabaseHas('contributions', ['user_id' => null, 'amount' => 4000, 'payer_name' => 'Former member']);
    }

    public function test_csv_export_neutralises_formulas(): void
    {
        $this->person('member', ['name' => '=HYPERLINK("x")']);
        $csv = $this->actingAs($this->person('admin'))->get('/export/members.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->actingAs($this->person('treasurer'))->get('/export/contributions.csv')->assertOk();
        $this->actingAs($this->person('leader'))->get('/export/contributions.csv')->assertForbidden();
    }

    public function test_first_administrator_command(): void
    {
        $this->artisan('kdtc:admin', ['--phone' => '0755123456', '--password' => 'long-enough', '--name' => 'Eng. Test'])->assertSuccessful();
        $this->artisan('kdtc:admin', ['--if-missing' => true])->assertSuccessful();
        $this->assertTrue(User::where('phone', '+255755123456')->first()->isAdmin());
        $this->assertSame(1, User::count());
    }

    public function test_a_member_is_suspended_deactivated_activated_and_deleted(): void
    {
        [$a, $admin] = [$this->person(), $this->person('admin')];
        $url = "/api/members/{$a->id}";
        $this->actingAs($a)->putJson("$url/status", ['status' => 'suspended', 'reason' => 'x'])->assertForbidden();
        $this->deleteJson($url, ['reason' => 'x'])->assertForbidden();
        $this->actingAs($admin)->putJson("$url/status", ['status' => 'inactive'])->assertJsonValidationErrors('reason');
        foreach (['suspended', 'inactive'] as $off) {
            $this->actingAs($admin)->putJson("$url/status", ['status' => $off, 'reason' => 'Amehama'])->assertOk();
            $this->assertSame([$off, 'Amehama'], [$a->fresh()->status, $a->fresh()->status_reason]);
            auth()->logout();
            $this->postJson('/api/login', ['phone' => $a->phone, 'password' => 'secret-123'])->assertJsonValidationErrors('phone');
        }
        $this->actingAs($admin)->putJson("$url/status", ['status' => 'active'])->assertOk();
        $this->assertSame(['active', null], [$a->fresh()->status, $a->fresh()->status_reason]);
        // not oneself, and never the last administrator
        $this->putJson("/api/members/{$admin->id}/status", ['status' => 'suspended', 'reason' => 'x'])->assertStatus(409);
        $this->deleteJson("/api/members/{$admin->id}", ['reason' => 'x'])->assertStatus(409);
        $this->deleteJson($url, ['reason' => 'Aliomba'])->assertOk();
        $this->assertNull($a->fresh());
        $this->postJson('/api/records-bin/'.\App\Models\DeletedRecord::sole()->id)->assertOk();
        $this->assertSame('active', $a->fresh()->status);
    }
}
