<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Centre;
use App\Models\Contribution;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\Notice;
use App\Models\Project;
use App\Models\Testimony;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeaturesTest extends TestCase
{
    use RefreshDatabase;

    // A real 1x1 JPEG
    private const JPEG = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==';

    private int $n = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CoreSeeder::class);
        $this->withHeader('X-Locale', 'en');
    }

    private function person(string $role = 'member', array $more = []): User
    {
        return User::create($more + ['name' => ucfirst($role).' Person', 'phone' => '+255711000'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
    }

    private function dept(string $kind): int { return Department::where('kind', $kind)->value('id'); }

    public function test_photo_is_public_only_with_consent_and_after_approval(): void
    {
        $member = $this->person('member', ['name' => 'Neema Ally']);
        $admin = $this->person('admin');
        $form = ['title' => 'T', 'body' => str_repeat('Mungu ni mwema sana. ', 10), 'category' => 'growth', 'name_display' => 'first', 'public_consent' => true, 'show_photo' => true];
        $public = fn () => $this->getJson('/api/state')->json('state.public.testimonies.0.photo');
        $this->actingAs($member)->postJson('/api/photo', ['image' => 'data:image/svg+xml;base64,PHN2Zz4='])->assertJsonValidationErrors('image');
        $this->actingAs($member)->postJson('/api/photo', ['image' => self::JPEG])->assertOk();
        $this->postJson('/api/testimonies', $form)->assertOk();
        $t = Testimony::first();
        $url = "/photos/testimonies/{$t->id}";
        $this->actingAs($this->person())->get($url)->assertNotFound();
        $this->actingAs($admin)->get($url)->assertOk();
        $this->actingAs($admin)->postJson("/api/testimonies/{$t->id}/approve")->assertOk();
        $this->assertNotNull($public());
        auth()->logout();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/photos/members/{$member->id}")->assertRedirect('/login');
        $this->actingAs($this->person())->get("/photos/members/{$member->id}")->assertNotFound();

        // a new photo waits for approval
        $this->actingAs($member)->postJson('/api/photo', ['image' => self::JPEG])->assertOk();
        $this->assertNull($public());
        auth()->logout();
        $this->get($url)->assertNotFound();
        $this->actingAs($admin)->postJson("/api/testimonies/{$t->id}/photo")->assertOk();
        $this->assertNotNull($public());

        // without a name there is no photo
        $this->actingAs($member)->putJson("/api/testimonies/{$t->id}", ['name_display' => 'anonymous'] + $form)->assertOk();
        $this->actingAs($admin)->postJson("/api/testimonies/{$t->id}/approve")->assertOk();
        $this->assertNull($public());
        $this->actingAs($member)->deleteJson('/api/photo')->assertOk()->assertJsonPath('state.me.photo', null);
    }

    public function test_an_administrator_alone_may_approve_but_not_once_someone_else_can(): void
    {
        $admin = $this->person('admin');
        $project = Project::where('nature', 'operations')->first();
        $ask = fn () => $this->actingAs($admin)->postJson('/api/expenses', ['description' => 'Rent', 'amount' => 5000, 'project_id' => $project->id, 'department_id' => Department::first()->id])->assertOk();
        $ask()->assertJsonPath('state.expenses.0.can_approve', true);
        $first = Expense::first();
        $this->assertSame($project->fund_id, $first->fund_id);
        $this->postJson("/api/expenses/{$first->id}/approve")->assertOk();
        $this->assertDatabaseHas('audit_entries', ['action' => 'Approved own expense']);

        $treasurer = $this->person('treasurer', ['name' => 'Catherine']);
        $ask()->assertJsonPath('state.expenses.0.can_approve', false)->assertJsonPath('state.expenses.0.waits_for', ['Catherine']);
        $second = Expense::latest('id')->first();
        $this->postJson("/api/expenses/{$second->id}/approve")->assertForbidden();
        $this->assertSame(1, Notice::where('user_id', $treasurer->id)->where('text_en', 'like', 'Expense waiting%')->count());
        $this->actingAs($treasurer)->postJson("/api/expenses/{$second->id}/approve")->assertOk();
    }

    public function test_expense_is_posted_to_an_open_project_and_can_be_paid_from_another_fund(): void
    {
        $admin = $this->person('admin');
        $offering = Fund::where('name_en', 'Offering')->first();
        $this->actingAs($admin)->postJson('/api/projects', ['name_sw' => 'Semina', 'nature' => 'training', 'fund_id' => Fund::first()->id, 'budget' => 100000, 'is_open' => true])->assertOk();
        $p = Project::latest('id')->first();
        $form = ['description' => 'Hall', 'amount' => 8000, 'project_id' => $p->id, 'department_id' => Department::first()->id];
        $this->postJson('/api/expenses', ['project_id' => null] + $form)->assertJsonValidationErrors('project_id');
        $this->postJson('/api/expenses', $form)->assertOk();
        $e = Expense::first();
        $this->postJson("/api/expenses/{$e->id}/approve")->assertOk();
        Contribution::create(['payer_name' => 'x', 'fund_id' => $offering->id, 'amount' => 9000, 'method' => 'Cash', 'paid_on' => now()->toDateString(), 'status' => 'confirmed']);
        $this->postJson("/api/expenses/{$e->id}/pay")->assertStatus(409);
        $this->postJson("/api/expenses/{$e->id}/pay", ['fund_id' => $offering->id])->assertOk();
        $this->assertSame(1000, $offering->balance());
        $row = collect($this->getJson('/api/state')->json('state.projects'))->firstWhere('id', $p->id);
        $this->assertSame(8000, $row['spent']);
        $this->putJson("/api/projects/{$p->id}", ['name_sw' => 'Semina', 'nature' => 'training', 'fund_id' => Fund::first()->id, 'is_open' => false])->assertOk();
        $this->postJson('/api/expenses', $form)->assertJsonValidationErrors('project_id');
        $this->actingAs($this->person('leader', ['department_id' => Department::first()->id]))->postJson('/api/projects', [])->assertForbidden();
    }

    public function test_class_progress_leads_to_a_certificate(): void
    {
        $admin = $this->person('admin');
        [$teacher, $a, $b] = [$this->person('member', ['name' => 'Teacher']), $this->person('member', ['name' => 'Asha']), $this->person('member', ['name' => 'Bahati'])];
        $this->actingAs($admin)->postJson('/api/classes', ['name' => 'Darasa 1', 'teacher_id' => $teacher->id, 'starts_on' => '2027-06-01'])->assertOk();
        $id = $this->getJson('/api/classes')->json('classes.0.id');
        $this->putJson("/api/classes/$id/students", ['ids' => [$a->id, $b->id]])->assertOk();
        $this->actingAs($a)->putJson("/api/classes/$id/week", ['week' => 1, 'ids' => [$a->id]])->assertForbidden();
        $this->assertSame([], $this->actingAs($a)->getJson('/api/classes')->assertJsonPath('classes.0.count', 2)->json('classes.0.students'));
        $this->actingAs($admin)->putJson("/api/classes/$id/week", ['week' => 1, 'ids' => []])->assertStatus(409);   // not opened yet
        $this->actingAs($teacher)->postJson("/api/classes/$id/weeks/1/activate", ['active' => true])->assertForbidden();
        for ($w = 1; $w <= 8; $w++) {
            $this->actingAs($admin)->postJson("/api/classes/$id/weeks/$w/activate", ['active' => true])->assertOk();
            $this->putJson("/api/classes/$id/week", ['week' => $w, 'ids' => $w < 7 ? [$a->id, $b->id] : [$a->id]])->assertOk();
        }
        $this->assertSame([8, 6], [$a->fresh()->weeks_completed, $b->fresh()->weeks_completed]);
        $this->assertNull($a->fresh()->completed_on);   // enough classes, but the class is still under way
        $this->passes($a, $id);
        $this->passes($b, $id);
        $this->actingAs($admin)->postJson("/api/classes/$id/weeks/10/activate", ['active' => true])->assertOk();
        $this->assertNotNull($a->fresh()->completed_on);
        $this->assertNull($b->fresh()->completed_on);
        $this->putJson("/api/classes/$id/week", ['week' => 10, 'ids' => [$b->id]])->assertOk();
        $this->assertNotNull($b->fresh()->completed_on);   // the seventh class
        $this->putJson("/api/classes/$id/week", ['week' => 10, 'ids' => []])->assertOk();
        $this->assertNull($b->fresh()->completed_on);
    }

    public function test_members_enrol_and_see_only_opened_weeks(): void
    {
        [$admin, $asha, $guest] = [$this->person('admin'), $this->person('member', ['name' => 'Asha']), $this->person('member', ['name' => 'Mgeni'])];
        $teacher = $this->person('member', ['name' => 'Teacher']);
        $this->travelTo(now()->setTime(8, 0));   // the lesson is in the afternoon, so nothing has opened by itself yet
        $this->actingAs($admin)->postJson('/api/classes', ['name' => 'Darasa 1', 'starts_on' => now()->toDateString(), 'start_time' => '16:00'])->assertOk();
        $class = $this->getJson('/api/classes')->assertJsonCount(10, 'classes.0.weeks')->assertJsonPath('classes.0.weeks.0.active', false)->assertJsonPath('classes.0.weeks.1.held_on', now()->addWeek()->toDateString())->json('classes.0');
        $id = $class['id'];
        $plan = ['title' => 'Mimi ni nani?', 'verse' => 'Mwanzo 1:27', 'held_on' => now()->toDateString(), 'teacher_id' => $teacher->id, 'notes' => 'Siri ya wiki'];
        $this->putJson("/api/classes/$id/weeks/1", $plan)->assertOk();
        $this->assertNull(\App\Models\ClassWeek::first()->title);   // the usual topic keeps both languages
        $this->postJson('/api/library', ['title' => 'Video ya darasa', 'kind' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'class_week_id' => $class['weeks'][0]['id']])->assertOk();
        $this->getJson('/api/library')->assertJsonCount(0, 'items');

        $see = fn () => $this->getJson('/api/classes')->assertOk();
        $this->actingAs($asha)->postJson("/api/classes/$id/enrol", ['in' => true])->assertOk();
        $see()->assertJsonPath('classes.0.enrolled', true)->assertJsonPath('classes.0.weeks.0.title_sw', 'Mimi ni nani?')->assertJsonPath('classes.0.weeks.0.teacher', 'Teacher')->assertJsonMissingPath('classes.0.weeks.0.notes')->assertJsonMissingPath('classes.0.weeks.0.materials');
        $this->postJson("/api/classes/$id/weeks/1/done", ['done' => true])->assertForbidden();
        $this->postJson('/api/library', ['title' => 'x', 'kind' => 'link', 'url' => 'https://a.test', 'class_week_id' => $class['weeks'][0]['id']])->assertForbidden();

        $this->actingAs($admin)->postJson("/api/classes/$id/weeks/1/activate", ['active' => true])->assertOk();
        $this->assertDatabaseHas('notices', ['user_id' => $asha->id, 'text_sw' => 'Wiki ya 1 imefunguliwa: Mimi ni nani?']);
        $this->actingAs($asha);
        $see()->assertJsonPath('classes.0.weeks.0.notes', 'Siri ya wiki')->assertJsonPath('classes.0.weeks.0.materials.0.title', 'Video ya darasa')->assertJsonMissingPath('classes.0.weeks.1.notes');
        $this->postJson("/api/classes/$id/weeks/1/done", ['done' => true])->assertOk();
        $this->assertSame(0, $asha->fresh()->weeks_completed);   // only the office's confirmation counts
        $this->actingAs($guest);
        $see()->assertJsonPath('classes.0.weeks.0.materials_count', 1)->assertJsonMissingPath('classes.0.weeks.0.materials');

        $this->actingAs($teacher);
        $see()->assertJsonPath('classes.0.weeks.0.claims', [$asha->id])->assertJsonPath('classes.0.weeks.1.can_teach', false);
        // A teacher sees the lesson and changes nothing in it.
        $see()->assertJsonPath('classes.0.weeks.0.notes', 'Siri ya wiki')->assertJsonPath('classes.0.students.0.name', 'Asha');
        $item = \App\Models\Resource::first();
        foreach ([['PUT', "$id/weeks/1", $plan], ['PUT', "$id/weeks/1/picture", ['picture' => null]], ['PUT', "$id/week", ['week' => 1, 'ids' => [$asha->id]]], ['POST', "$id/weeks/1/activate", ['active' => false]],
            ['DELETE', "$id/weeks/1/materials/{$item->id}", []], ['PUT', "$id/students", ['ids' => []]], ['PUT', $id, ['name' => 'X', 'starts_on' => now()->toDateString()]]] as [$how, $where, $what]) {
            $this->json($how, "/api/classes/$where", $what)->assertForbidden();
        }
        $this->postJson('/api/library', ['title' => 'x', 'kind' => 'link', 'url' => 'https://a.test', 'class_week_id' => $class['weeks'][0]['id']])->assertForbidden();
        $this->postJson('/api/library/upload', ['name' => 'a.pdf', 'size' => 5])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/classes/$id/week", ['week' => 1, 'ids' => [$asha->id]])->assertOk();
        $this->assertSame(1, $asha->fresh()->weeks_completed);
        $this->assertTrue($item->opensFor($asha->fresh()));
        $this->assertFalse($item->opensFor($guest));
        $this->deleteJson("/api/classes/$id/weeks/1/materials/{$item->id}")->assertOk();
        $this->assertSame(0, \App\Models\Resource::count());

        $this->actingAs($admin)->putJson("/api/classes/$id", ['name' => 'Darasa 1', 'starts_on' => now()->addDays(3)->toDateString(), 'enrolling' => false])->assertOk();
        $this->assertSame([now()->toDateString(), now()->addDays(10)->toDateString()], \App\Models\ClassWeek::orderBy('week')->limit(2)->pluck('held_on')->all());
        $this->actingAs($guest)->postJson("/api/classes/$id/enrol", ['in' => true])->assertStatus(409);
    }

    public function test_a_class_has_a_cover_of_its_own_or_that_of_its_first_lesson(): void
    {
        $this->actingAs($this->person('admin'));
        $form = ['name' => 'Safari', 'starts_on' => now()->toDateString(), 'start_time' => '16:00'];
        $this->postJson('/api/classes', $form)->assertOk();
        $id = $this->getJson('/api/classes')->assertJsonPath('classes.0.picture', '/weeks/sw-1.jpg')->assertJsonPath('classes.0.own_cover', false)->json('classes.0.id');
        $this->putJson("/api/classes/$id", $form + ['image' => 'data:image/jpeg;base64,'.base64_encode('no')])->assertJsonValidationErrors('image');
        ob_start(); imagejpeg(imagecreatetruecolor(16, 9)); $jpeg = ob_get_clean();
        $this->putJson("/api/classes/$id", $form + ['image' => 'data:image/jpeg;base64,'.base64_encode($jpeg)])->assertOk();
        $at = $this->getJson('/api/public/classes')->json('classes.0.picture');
        $this->assertStringStartsWith("/picha/programu/class/$id?v=", $at);
        $this->get($at)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->putJson("/api/classes/$id", $form + ['no_image' => true])->assertOk();
        $this->getJson('/api/public/classes')->assertJsonPath('classes.0.picture', '/weeks/sw-1.jpg');
    }

    public function test_pledge_counts_confirmed_contributions(): void
    {
        $u = $this->person();
        $fund = Fund::where('is_campaign', true)->first();
        $form = ['fund_id' => $fund->id, 'amount' => 100000, 'due_on' => now()->addMonths(6)->toDateString()];
        $this->actingAs($u)->postJson('/api/pledges', $form)->assertOk();
        $this->postJson('/api/pledges', $form)->assertJsonValidationErrors('fund_id');
        Contribution::create(['user_id' => $u->id, 'fund_id' => $fund->id, 'amount' => 30000, 'method' => 'Cash', 'paid_on' => now()->toDateString(), 'status' => 'confirmed']);
        Contribution::create(['user_id' => $u->id, 'fund_id' => $fund->id, 'amount' => 50000, 'method' => 'Cash', 'paid_on' => now()->toDateString(), 'status' => 'pending']);
        $this->getJson('/api/pledges')->assertJsonPath('0.paid', 30000);
        $this->actingAs($this->person())->getJson('/api/pledges?all=1')->assertJsonCount(0);
        $this->actingAs($this->person('treasurer'))->getJson('/api/pledges?all=1')->assertJsonCount(1);
    }

    public function test_the_budget_is_made_by_the_departments_and_shared_from_the_main_amount(): void
    {
        [$a, $b] = Department::orderBy('id')->limit(2)->pluck('id')->all();
        [$admin, $treasurer, $leader, $member] = [$this->person('admin'), $this->person('treasurer'), $this->person('leader', ['department_id' => $a]), $this->person()];
        $y = now()->year;
        $lines = [['name' => 'Kamera', 'quantity' => 2, 'price' => 300000], ['name' => 'Data', 'quantity' => 12, 'price' => 50000]];
        $plan = ['year' => $y, 'department_id' => $a, 'send' => true, 'lines' => $lines];
        $this->actingAs($member)->getJson('/api/budgets')->assertForbidden();
        $this->actingAs($leader)->putJson('/api/budgets/plan', ['lines' => [['name' => '', 'quantity' => 0, 'price' => null]]] + $plan)->assertJsonValidationErrors(['lines.0.name', 'lines.0.quantity', 'lines.0.price']);
        $this->putJson('/api/budgets/plan', ['department_id' => $b] + $plan)->assertForbidden();
        $this->putJson('/api/budgets/plan', $plan)->assertOk();
        $this->assertSame(1, Notice::where('user_id', $treasurer->id)->where('page', 'budget')->where('text_en', 'like', '%1,200,000')->count());
        $this->getJson("/api/budgets?year=$y")->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.asked', 1200000)->assertJsonPath('total', null)->assertJsonPath('received', null)->assertJsonPath('may_share', false);
        foreach ([['PUT', 'budgets', ['year' => $y, 'given' => []]], ['POST', 'budgets/return', ['year' => $y, 'department_id' => $a, 'reason' => 'x']], ['POST', 'budgets/approve', ['year' => $y, 'approve' => true]]] as [$how, $where, $what]) {
            $this->json($how, "/api/$where", $what)->assertForbidden();
        }
        $this->get("/export/budget.csv?year=$y")->assertForbidden();

        $this->actingAs($treasurer)->postJson('/api/budgets/return', ['year' => $y, 'department_id' => $a, 'reason' => 'Punguza kamera'])->assertOk();
        $this->assertSame(1, Notice::where('user_id', $leader->id)->where('text_sw', 'like', '%Punguza kamera')->count());
        $this->actingAs($leader)->getJson("/api/budgets?year=$y")->assertJsonPath('rows.0.status', 'returned')->assertJsonPath('rows.0.reason', 'Punguza kamera');
        $this->putJson('/api/budgets/plan', $plan)->assertOk();

        // The main amount cannot be passed.
        $give = fn ($x, $z, $total) => ['year' => $y, 'total' => $total, 'given' => [['department_id' => $a, 'amount' => $x], ['department_id' => $b, 'amount' => $z]]];
        $this->actingAs($admin)->postJson('/api/budgets/approve', ['year' => $y, 'approve' => true])->assertStatus(409);
        $this->actingAs($treasurer)->putJson('/api/budgets', $give(1200000, 900000, 2000000))->assertJsonValidationErrors('total');
        $this->putJson('/api/budgets', $give(1000000, 700000, 2000000))->assertOk();
        $this->postJson('/api/budgets/approve', ['year' => $y, 'approve' => true])->assertForbidden();
        $this->actingAs($admin)->postJson('/api/budgets/approve', ['year' => $y, 'approve' => true])->assertOk();
        $this->assertSame(1, Notice::where('user_id', $leader->id)->where('text_en', 'like', '%approved%1,000,000')->count());
        $this->assertSame(0, Notice::where('user_id', $member->id)->where('page', 'budget')->count());
        $this->getJson("/api/budgets?year=$y")->assertJsonPath('total', 2000000)->assertJsonPath('approved_by', $admin->name)->assertJsonPath('rows.0.budget', 1000000);
        $this->assertStringContainsString('Kamera', $this->get("/export/budget.csv?year=$y")->assertOk()->streamedContent());

        // Approved: closed for everyone until it is opened again.
        $this->putJson('/api/budgets', $give(1, 1, null))->assertStatus(409);
        $this->actingAs($leader)->putJson('/api/budgets/plan', $plan)->assertStatus(409);
        $this->getJson('/api/state')->assertJsonCount(1, 'state.department_budgets')->assertJsonPath('state.department_budgets.0.budget', 1000000);
        $this->actingAs($admin)->postJson('/api/budgets/approve', ['year' => $y, 'approve' => false])->assertOk();
        $this->putJson('/api/budgets', $give(5, 6, null))->assertOk();
    }

    public function test_a_payment_for_a_pledge_waits_for_the_treasurer(): void
    {
        [$u, $treasurer] = [$this->person(), $this->person('treasurer')];
        $fund = Fund::where('is_campaign', true)->first(); $other = Fund::where('id', '!=', $fund->id)->first();
        $this->actingAs($u)->postJson('/api/pledges', ['fund_id' => $fund->id, 'amount' => 100000, 'due_on' => now()->addMonth()->toDateString()])->assertOk();
        $id = $this->getJson('/api/pledges')->json('0.id');
        $pay = ['pledge_id' => $id, 'fund_id' => $other->id, 'amount' => 40000, 'method' => 'M-Pesa', 'reference' => 'PL1', 'paid_on' => now()->toDateString()];
        $this->actingAs($this->person())->postJson('/api/contributions', $pay)->assertNotFound();
        $fund->update(['is_open' => false]);   // a promise may be completed after the fund closed
        $this->actingAs($u)->postJson('/api/contributions', $pay)->assertOk()->assertJsonPath('state.my_contributions.0.fund_id', $fund->id)->assertJsonPath('state.my_contributions.0.pledge_id', $id);
        $this->getJson('/api/pledges')->assertJsonPath('0.paid', 0)->assertJsonPath('0.waiting', 40000);
        $row = Contribution::where('reference', 'PL1')->first();
        $this->postJson("/api/contributions/{$row->id}/confirm")->assertForbidden();
        $this->actingAs($treasurer)->getJson('/api/state')->assertJsonPath('state.pending_contributions.0.pledge.amount', 100000);
        $this->postJson("/api/contributions/{$row->id}/confirm")->assertOk();
        $this->assertStringContainsString('TZS 60,000', \App\Models\Notice::where('user_id', $u->id)->latest('id')->value('text_en'));
        $this->actingAs($u)->getJson('/api/pledges')->assertJsonPath('0.paid', 40000)->assertJsonPath('0.waiting', 0);
        $this->postJson('/api/contributions', ['reference' => 'PL2', 'amount' => 60000] + $pay)->assertOk();
        $this->actingAs($treasurer)->postJson('/api/contributions/'.Contribution::where('reference', 'PL2')->value('id').'/confirm')->assertOk();
        $this->actingAs($u)->postJson('/api/contributions', ['reference' => 'PL3'] + $pay)->assertStatus(409);
        // what was paid for the first pledge is not counted again for the next one
        $fund->update(['is_open' => true]);
        $this->postJson('/api/pledges', ['fund_id' => $fund->id, 'amount' => 50000, 'due_on' => now()->addMonth()->toDateString()])->assertOk();
        $this->assertSame(0, \App\Models\Pledge::latest('id')->first()->paid());
    }

    public function test_care_finds_people_who_missed_three_sessions(): void
    {
        $welfare = $this->person('member', ['department_id' => $this->dept('welfare'), 'position' => 'assistant']);
        [$here, $away] = [$this->person('member', ['name' => 'Here']), $this->person('member', ['name' => 'Away'])];
        $session = \App\Models\WeeklySession::first();
        foreach ([1, 2, 3] as $i) {
            $day = now()->subWeeks($i)->toDateString();
            $a = Activity::create(['title_sw' => 'S', 'title_en' => 'S', 'starts_on' => $day, 'weekly_session_id' => $session->id]);
            $a->people()->attach([$here->id => ['attended' => true], $welfare->id => ['attended' => true]]);
        }
        $this->actingAs($here)->getJson('/api/care')->assertJsonCount(0, 'absent')->assertJsonCount(0, 'people');
        $this->actingAs($welfare)->getJson('/api/care')->assertJsonPath('absent.0.name', 'Away')->assertJsonCount(1, 'absent');
        $this->postJson('/api/care', ['user_id' => $away->id, 'reason' => 'absent', 'assigned_to' => $here->id])->assertOk();
        $this->getJson('/api/care')->assertJsonCount(0, 'absent');
        $id = $this->actingAs($here)->getJson('/api/care')->json('follow_ups.0.id');
        $this->actingAs($this->person())->postJson("/api/care/$id/finish", ['outcome' => 'x'])->assertForbidden();
        $this->actingAs($here)->postJson("/api/care/$id/finish", ['outcome' => 'Visited'])->assertOk();
    }

    public function test_tasks_assets_library_and_budget_permissions(): void
    {
        $media = Department::where('name_en', 'Media')->value('id');
        $leader = $this->person('leader', ['department_id' => $media, 'position' => 'leader']);
        $mate = $this->person('member', ['department_id' => $media]);
        $other = $this->person();
        $task = ['title' => 'Edit video', 'department_id' => $media, 'assigned_to' => $mate->id];
        $this->actingAs($mate)->postJson('/api/tasks', $task)->assertForbidden();
        $this->actingAs($leader)->postJson('/api/tasks', ['assigned_to' => $other->id] + $task)->assertJsonValidationErrors('assigned_to');
        $this->postJson('/api/tasks', $task)->assertOk();
        $this->actingAs($other)->getJson('/api/tasks')->assertJsonCount(0);
        $id = $this->actingAs($mate)->getJson('/api/tasks')->json('0.id');
        $this->assertSame(1, $this->getJson('/api/state')->json('state.counts.tasks'));
        $this->postJson("/api/tasks/$id/finish", ['done' => true])->assertOk()->assertJsonPath('state.counts.tasks', 0);

        $asset = ['name' => 'Viti', 'quantity' => 50, 'condition' => 'good'];
        $this->actingAs($leader)->postJson('/api/assets', $asset)->assertForbidden();
        $builder = $this->person('member', ['department_id' => $this->dept('building'), 'position' => 'assistant']);
        $this->actingAs($builder)->postJson('/api/assets', $asset)->assertOk();
        $this->getJson('/api/assets')->assertJsonPath('0.quantity', 50);
        $this->actingAs($mate)->getJson('/api/assets')->assertForbidden();

        $book = ['title' => 'Wiki 1', 'url' => 'https://example.org/1', 'kind' => 'video', 'week' => 1];
        $this->actingAs($mate)->postJson('/api/library', $book)->assertForbidden();
        $this->actingAs($leader)->postJson('/api/library', ['url' => 'javascript:alert(1)'] + $book)->assertJsonValidationErrors('url');
        $this->postJson('/api/library', $book)->assertOk();
        $this->actingAs($mate)->getJson('/api/library')->assertJsonCount(1, 'items');

        $budget = ['year' => 2027, 'total' => null, 'given' => [['department_id' => $media, 'amount' => 500000]]];
        $this->actingAs($leader)->putJson('/api/budgets', $budget)->assertForbidden();
        $this->actingAs($this->person('treasurer'))->putJson('/api/budgets', $budget)->assertOk();
        $this->actingAs($leader)->getJson('/api/budgets?year=2027')->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.budget', 500000);
    }

    public function test_report_adds_up_and_names_no_giver(): void
    {
        $u = $this->person('member', ['name' => 'Secret Giver', 'region' => 'Mbeya']);
        $fund = Fund::first();
        foreach ([['2026-10-05', 1000], ['2026-11-05', 2000], ['2026-08-05', 700]] as [$day, $amount]) {
            Contribution::create(['user_id' => $u->id, 'fund_id' => $fund->id, 'amount' => $amount, 'method' => 'M-Pesa', 'paid_on' => $day, 'status' => 'confirmed']);
        }
        $p = Project::first();
        Expense::create(['department_id' => Department::first()->id, 'fund_id' => $fund->id, 'project_id' => $p->id, 'description' => 'x', 'amount' => 400, 'requested_on' => '2026-10-01', 'paid_on' => '2026-10-10', 'status' => 'paid']);
        Centre::create(['name' => 'Kituo A']);
        $r = app(\App\Services\ReportBuilder::class)->build(\Carbon\CarbonImmutable::parse('2026-10-01'), \Carbon\CarbonImmutable::parse('2026-11-30'));
        $f = json_decode(json_encode($r['finance']), true);
        $this->assertSame([3000, 400, 700, ['month' => '2026-10', 'in' => 1000, 'out' => 400], 400], [$f['received'], $f['spent'], $f['received_before'], $f['months'][0], $f['projects'][0]['spent']]);
        $this->assertStringNotContainsString('Secret Giver', json_encode($r));
    }

    public function test_notices_reach_the_member_and_can_be_read(): void
    {
        $u = $this->person('member', ['status' => 'pending']);
        $this->actingAs($this->person('admin'))->postJson("/api/members/{$u->id}/approve")->assertOk();
        $this->actingAs($u->fresh())->getJson('/api/state')->assertJsonPath('state.notices.0.read', false)->assertJsonPath('state.notices.0.time', now()->format('H:i'));
        $this->postJson('/api/notices/read')->assertOk()->assertJsonPath('state.notices.0.read', true);
    }

    public function test_the_office_operator_only_ticks_who_came(): void
    {
        $category = \App\Models\Leadership::where('name_sw', 'Operator wa ofisi')->first();
        $operator = $this->person('leader', ['name' => 'Operator', 'leadership_id' => $category->id]);
        [$asha, $juma, $neema] = [$this->person('member', ['name' => 'Asha']), $this->person('member', ['name' => 'Juma']), $this->person('member', ['name' => 'Neema'])];
        $today = now()->toDateString();
        $event = Activity::create(['title_sw' => 'Semina', 'title_en' => 'Seminar', 'starts_on' => $today, 'start_time' => '09:00']);
        $later = Activity::create(['title_sw' => 'Kesho', 'title_en' => 'Later', 'starts_on' => now()->addDays(3)->toDateString()]);
        $class = \App\Models\StudyClass::create(['name' => 'D1', 'starts_on' => $today]);

        // members put themselves on the lists
        $this->actingAs($asha)->postJson("/api/activities/{$event->id}/going", ['going' => true])->assertOk();
        $this->postJson("/api/activities/{$later->id}/going", ['going' => true])->assertOk();
        $this->postJson("/api/classes/{$class->id}/enrol", ['in' => true])->assertOk();
        $this->getJson('/api/attendance')->assertForbidden();
        $tick = fn ($type, $id, $who, $came = true) => $this->postJson('/api/attendance', ['type' => $type, 'id' => $id, 'user_id' => $who->id, 'came' => $came]);
        $tick('event', $event->id, $asha)->assertForbidden();

        $this->actingAs($operator)->getJson('/api/state')->assertJsonPath('state.me.can.attendance', true)->assertJsonPath('state.me.can.classes', false)->assertJsonPath('state.me.can.activities', false)->assertJsonPath('state.me.can.seeFinance', false);
        $lists = collect($this->getJson('/api/attendance')->assertOk()->json('lists'));
        $this->assertSame(['Asha'], array_column($lists->firstWhere('title_sw', 'Semina')['people'], 'name'));
        $list = $lists->firstWhere('type', 'class');
        $this->assertSame([['Asha'], [false], true], [array_column($list['people'], 'name'), array_column($list['people'], 'came'), $list['can_tick']]);

        $tick('event', $event->id, $asha)->assertOk();
        $tick('event', $event->id, $juma)->assertOk();     // came without putting their name down
        $tick('class', $list['id'], $asha)->assertOk();    // its day has come, though the coordinator has not opened it
        $tick('class', $list['id'], $neema)->assertOk();
        $tick('event', $later->id, $asha)->assertStatus(409);
        $next = $class->weeks()->where('week', 2)->value('id');
        $tick('class', $next, $asha)->assertStatus(409);
        $this->assertSame([1, 1], [$asha->fresh()->weeks_completed, $neema->fresh()->weeks_completed]);
        $this->assertSame(2, $class->students()->count());
        $people = collect($this->getJson('/api/attendance')->json('lists'))->firstWhere('title_sw', 'Semina')['people'];
        $this->assertSame([['Asha', true, true], ['Juma', false, true]], array_map(fn ($p) => [$p['name'], $p['listed'], $p['came']], $people));
        $tick('class', $list['id'], $asha, false)->assertOk();
        $this->assertSame(0, $asha->fresh()->weeks_completed);

        // a claim waits for the operator until it is ticked
        $class->weeks()->where('week', 1)->first()->update(['activated_at' => now()]);
        $this->actingAs($asha)->postJson("/api/classes/{$class->id}/weeks/1/done", ['done' => true])->assertOk();
        $this->actingAs($operator)->getJson('/api/attendance')->assertJsonPath('waiting.0.count', 1);
        $tick('class', $list['id'], $asha)->assertOk();
        $this->getJson('/api/attendance')->assertJsonCount(0, 'waiting');
        $this->getJson('/api/state')->assertJsonPath('state.counts.attendance', 0);
    }

    public function test_graduates_get_a_numbered_certificate_that_can_be_sent(): void
    {
        [$admin, $asha, $juma] = [$this->person('admin', ['email' => 'me@kdtc.test']), $this->person('member', ['name' => 'Asha O\'Neil (Jr)', 'email' => 'asha@kdtc.test']), $this->person('member', ['name' => 'Juma'])];
        $year = now()->year;
        $this->actingAs($admin)->putJson('/api/certificates/start', ['last' => 14])->assertOk();
        $asha->setWeeks(7);
        $juma->setWeeks(10);
        $rows = $this->getJson('/api/certificates')->assertJsonCount(2, 'rows')->assertJsonPath('last', 16)->assertJsonPath('mail.ready', false)->json('rows');
        $this->assertSame(["KDTC/$year/PDJ/016", "KDTC/$year/PDJ/015"], array_column($rows, 'number'));
        $this->putJson('/api/certificates/start', ['last' => 10])->assertJsonValidationErrors('last');
        $id = $rows[1]['id'];

        // email
        \Illuminate\Support\Facades\Http::fake(['api.brevo.com/*' => \Illuminate\Support\Facades\Http::sequence()->push(['messageId' => 'x'], 201)->push(['message' => 'sender not valid'], 400)]);
        $this->postJson("/api/certificates/$id/email")->assertStatus(409);
        $this->putJson('/api/certificates/mail', ['way' => 'brevo', 'from' => 'kdtc@kdtc.test', 'name' => 'KDTC'])->assertJsonValidationErrors('key');
        $this->putJson('/api/certificates/mail', ['way' => 'brevo', 'key' => 'secret-key', 'from' => 'kdtc@kdtc.test', 'name' => 'KDTC'])->assertOk();
        $this->assertStringNotContainsString('secret-key', $this->getJson('/api/certificates')->getContent().\App\Models\Setting::find('mail')->getRawOriginal('value'));
        $this->postJson("/api/certificates/$id/email")->assertOk();
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r->header('api-key')[0] === 'secret-key' && $r['to'][0]['email'] === 'asha@kdtc.test' && str_starts_with(base64_decode($r['attachment'][0]['content']), '%PDF'));
        $this->assertNotNull(\App\Models\Certificate::find($id)->emailed_at);
        $this->postJson('/api/certificates/test')->assertStatus(502);
        $this->postJson("/api/certificates/{$rows[0]['id']}/email")->assertStatus(409);   // no address
        $this->postJson("/api/certificates/{$rows[0]['id']}/whatsapp")->assertOk();

        // files: the member, the coordinator, and whoever holds the link
        $this->get("/export/certificate/$id")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/export/certificate-sample')->assertOk();
        $this->actingAs($juma)->get("/export/certificate/$id")->assertNotFound();
        $this->get('/export/certificate-sample')->assertForbidden();
        $this->getJson('/api/certificates')->assertForbidden();
        $this->getJson('/api/state')->assertJsonPath('state.my_certificate.number', "KDTC/$year/PDJ/016");
        $this->get('/files/certificate-design')->assertOk();
        $this->actingAs($this->person())->get('/files/certificate-design')->assertNotFound();
        auth()->logout();
        $link = parse_url($rows[1]['link'], PHP_URL_PATH);
        $this->get($link)->assertOk()->assertSee("KDTC/$year/PDJ/015")->assertSee('Asha');
        $this->get("$link/pdf")->assertOk();
        $this->get('/cheti/'.str_repeat('a', 40))->assertNotFound();
        $this->get('/cheti/mfano')->assertOk()->assertSee('Mfano tu')->assertDontSee('Cheti halali');
        $this->get('/cheti/mfano/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // a correction takes it back and keeps its number
        $asha->fresh()->setWeeks(3);
        $this->get("$link/pdf")->assertNotFound();
        $asha->fresh()->setWeeks(8);
        $this->assertSame("KDTC/$year/PDJ/015", $asha->fresh()->certificate->number);
        $this->assertSame(16, app(\App\Services\Certificates::class)->last($year));
    }

    public function test_visitors_see_classes_but_nothing_that_opens(): void
    {
        $admin = $this->person('admin');
        $class = \App\Models\StudyClass::create(['name' => 'Darasa la Januari', 'teacher_id' => $admin->id, 'starts_on' => now()->toDateString()]);
        [$one, $two] = $class->weeks()->limit(2)->get();
        $this->actingAs($admin)->postJson('/api/library', ['title' => 'Somo la video', 'kind' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'class_week_id' => $one->id])->assertOk();
        $this->postJson('/api/library', ['title' => 'Bado', 'kind' => 'link', 'url' => 'https://hidden.test/two', 'class_week_id' => $two->id])->assertOk();
        $this->postJson('/api/library', ['title' => 'Hati ya maktaba', 'kind' => 'document', 'url' => 'https://hidden.test/doc'])->assertOk();
        $one->update(['notes' => 'Zoom siri 123', 'activated_at' => now()]);
        ob_start();
        imagejpeg(imagecreatetruecolor(40, 30));
        $jpeg = ob_get_clean();
        $this->putJson("/api/classes/{$class->id}/weeks/2/picture", ['picture' => 'data:image/jpeg;base64,PHN2Zz4='])->assertJsonValidationErrors('picture');
        $this->putJson("/api/classes/{$class->id}/weeks/2/picture", ['picture' => 'data:image/jpeg;base64,'.base64_encode($jpeg)])->assertOk();
        auth()->logout();

        $seen = $this->getJson('/api/public/classes')->assertOk()->assertJsonCount(10, 'classes.0.weeks')->assertJsonMissingPath('classes.0.weeks.0.materials')->assertJsonPath('classes.0.weeks.0.has_notes', true)->assertJsonMissingPath('classes.0.weeks.1.materials')->assertJsonCount(1, 'library');
        // the notes of an open lesson are for everyone, unless the teacher keeps them for the students
        $this->getJson("/api/public/lessons/{$one->id}")->assertOk()->assertJsonPath('lesson.notes', 'Zoom siri 123')->assertDontSee('Somo la video')->assertJsonPath('lesson.next.open', false)->assertDontSee('dQw4w9WgXcQ');
        $this->get("/somo/{$one->id}")->assertOk()->assertSee('og:title', false);
        $this->actingAs($admin)->putJson("/api/classes/{$class->id}/weeks/1", ['held_on' => $one->held_on, 'title' => 'Mimi ni nani?', 'title_en' => 'Who am I really?', 'notes' => 'Zoom siri 123', 'notes_en' => "## Made in His image\nYou are known"])->assertOk();
        auth()->logout();
        $this->getJson("/api/public/lessons/{$one->id}")->assertJsonPath('lesson.title_sw', $one->words(\App\Models\Lesson::get()->keyBy('week'))['title_sw'])->assertJsonPath('lesson.title_en', 'Who am I really?')->assertJsonPath('lesson.notes_en', "## Made in His image\nYou are known");
        $this->assertSame('Made in His image You are known', $this->getJson('/api/public/classes')->json('classes.0.weeks.0.read.first_en'));
        $two->update(['notes' => 'Bado mapema']);
        $this->getJson("/api/public/lessons/{$two->id}")->assertNotFound();
        $two->update(['notes' => null]);
        $this->actingAs($admin)->putJson("/api/classes/{$class->id}/weeks/1", ['held_on' => $one->held_on, 'notes' => 'Zoom siri 123', 'notes_private' => true])->assertOk();
        auth()->logout();
        $this->getJson("/api/public/lessons/{$one->id}")->assertNotFound();
        $this->get("/somo/{$one->id}")->assertOk()->assertDontSee('siri');
        $seen = $this->getJson('/api/public/classes')->assertOk();
        foreach (['dQw4w9WgXcQ', 'hidden.test', 'Zoom siri', 'Bado'] as $secret) {
            $this->assertStringNotContainsString($secret, $seen->getContent());
        }
        $this->get($seen->json('classes.0.weeks.1.picture'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        \Illuminate\Support\Facades\Http::fake(['i.ytimg.com/*' => \Illuminate\Support\Facades\Http::response($jpeg)]);
        $this->get('/picha/kifaa/'.\App\Models\Resource::where('title', 'Somo la video')->value('id'))->assertNotFound();   // of a class: members only
        $this->get('/picha/kifaa/'.\App\Models\Resource::create(['title' => 'Wazi', 'kind' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ'])->id)->assertOk();
        $this->get('/picha/kifaa/'.\App\Models\Resource::where('title', 'Bado')->value('id'))->assertNotFound();
        $this->postJson("/api/classes/{$class->id}/enrol", ['in' => true])->assertUnauthorized();

        // registering from the class: in it once approved
        $this->postJson('/api/register', ['profession' => 'Mwalimu', 'children' => 0, 'district' => 'Ubungo', 'ward' => 'Sinza', 'street' => 'Sinza A', 'baptised' => 'yes', 'church_role' => 'sina', 'needs' => ['word'], 'free' => ['sunday'], 'heard' => 'friend', 'contact_name' => 'Mama', 'contact_phone' => '0755000999', 'saved' => 'yes', 'saved_when' => '2015', 'gender' => 'female', 'age_group' => '25-34', 'marital' => 'married', 'education' => 'degree', 'work' => 'business'] + ['name' => 'Mgeni', 'phone' => '0755123123', 'region' => 'Mbeya', 'church' => 'K', 'password' => 'secret-123', 'agree' => true, 'wants_class_id' => $class->id])->assertOk();
        $new = User::where('name', 'Mgeni')->first();
        $this->assertSame(0, $class->students()->count());
        $this->actingAs($admin)->postJson("/api/members/{$new->id}/approve")->assertOk();
        $this->assertTrue($class->students()->whereKey($new->id)->exists());
    }

    public function test_public_numbers_are_counted_and_controlled(): void
    {
        $admin = $this->person('admin');
        $this->person('member', ['status' => 'pending']);
        $see = fn () => collect($this->postJson('/api/public/visit')->assertOk()->json('rows'))->pluck('value', 'key');
        $first = $this->postJson('/api/public/visit')->assertOk()->assertCookie('kdtc_visitor');
        $this->assertSame(1, collect($first->json('rows'))->firstWhere('key', 'visits')['value']);
        $this->withCredentials()->withCookie('kdtc_visitor', '1');
        $this->assertSame([1, 1, false], [$see()['visits'], $see()['members'], $see()->has('certificates')]);   // same device; pending and zero are left out
        $this->putJson('/api/settings/numbers', [])->assertUnauthorized();
        $this->actingAs($admin)->putJson('/api/settings/numbers', ['min' => 5, 'hidden' => [], 'before' => ['visits' => 900]])->assertJsonValidationErrors('before');
        $this->putJson('/api/settings/numbers', ['min' => 5, 'hidden' => ['testimonies'], 'before' => ['certificates' => 40, 'testimonies' => 9]])->assertOk();
        $this->assertSame(['certificates' => 40], $see()->only(['members', 'visits', 'certificates', 'testimonies'])->all());
        $this->putJson('/api/certificates/start', ['last' => 43])->assertOk();
        $this->assertSame(83, $see()['certificates']);
        $this->getJson('/api/settings/numbers')->assertJsonPath('rows.0.count', 1);

        // those who received Jesus: a person once, a visitor by phone, and not those who were saved already
        $row = fn ($more) => \App\Models\FollowUp::create($more + ['reason' => 'salvation', 'result' => 'saved', 'done_on' => now()->toDateString()]);
        $row(['user_id' => $admin->id]); $row(['user_id' => $admin->id]);
        $row(['guest_name' => 'A', 'guest_phone' => '255700000001']); $row(['guest_name' => 'A', 'guest_phone' => '255700000001']);
        $row(['user_id' => $admin->id, 'result' => 'already']);
        $this->putJson('/api/settings/numbers', ['min' => 1, 'hidden' => [], 'before' => ['saved' => 5]])->assertOk();
        $this->assertSame(7, $see()['saved']);
        $this->putJson('/api/settings/numbers', ['min' => 1, 'hidden' => ['saved'], 'before' => ['saved' => 5]])->assertOk();
        $this->assertFalse($see()->has('saved'));
    }

    public function test_a_closed_week_or_class_is_shown_as_ended(): void
    {
        $admin = $this->person('admin');
        $class = \App\Models\StudyClass::create(['name' => 'Darasa', 'teacher_id' => $admin->id, 'starts_on' => now()->toDateString()]);
        $set = fn (int $week, bool $on) => $this->actingAs($admin)->postJson("/api/classes/{$class->id}/weeks/$week/activate", ['active' => $on])->assertOk();
        $see = fn (int $n) => collect($this->getJson('/api/public/classes')->json("classes.0.weeks.$n"))->only(['active', 'ended'])->values()->all();
        $this->assertSame([true, false], $see(0));
        $set(1, false);
        $this->assertSame([false, true], $see(0));
        $set(2, true);
        $set(2, false);
        $this->assertSame([false, false], $see(1));   // its day is still to come
        $set(1, true);
        $this->assertSame([true, false], $see(0));
        $this->getJson('/api/public/classes')->assertJsonCount(0, 'finished');
        $this->putJson("/api/classes/{$class->id}", ['name' => 'Darasa', 'starts_on' => $class->starts_on, 'is_open' => false, 'enrolling' => false])->assertOk();
        $this->getJson('/api/public/classes')->assertJsonCount(0, 'classes')->assertJsonPath('finished.0.name', 'Darasa');
    }

    public function test_churches_apply_and_the_centre_is_added_on_approval(): void
    {
        $admin = $this->person('admin');
        $form = ['purpose' => 'partner', 'kind' => 'church', 'umbrella' => 'cpct', 'church' => 'Kanisa la Neema', 'denomination' => 'JCAC', 'members' => 120, 'region' => 'Mbeya', 'district' => 'Chunya', 'ward' => 'Itewe', 'pastor' => 'Mch. Juma', 'pastor_phone' => '0755000111', 'contact_name' => 'Asha', 'contact_role' => 'Katibu', 'contact_phone' => '0755000222', 'contact_email' => 'asha@church.test',
            'students' => 30, 'seats' => 50, 'facilitators' => 2, 'equipment' => ['sound', 'power'], 'days' => 'Jumapili', 'start_on' => now()->addMonth()->toDateString(), 'reason' => 'Kukua', 'authorised' => true, 'agree' => true];
        $this->postJson('/api/public/partners', [])->assertJsonValidationErrors(['church', 'pastor_phone', 'reason', 'authorised', 'agree']);
        $this->postJson('/api/public/partners', ['company' => 'spam'] + $form)->assertOk();
        $this->assertSame(0, \App\Models\PartnerApplication::count());
        $this->postJson('/api/public/partners', $form)->assertOk()->assertJsonPath('number', 'KDTC-P-001');
        $this->postJson('/api/public/partners', $form)->assertJsonValidationErrors('church');
        $this->assertSame(1, Notice::where('user_id', $admin->id)->where('page', 'partners')->count());
        $this->actingAs($this->person())->getJson('/api/partners')->assertForbidden();
        $id = $this->actingAs($admin)->getJson('/api/partners')->assertOk()->assertJsonPath('rows.0.contact_phone', '+255755000222')->json('rows.0.id');
        $this->getJson('/api/state')->assertJsonPath('state.counts.partners', 1);
        \App\Models\Setting::updateOrCreate(['key' => 'mail'], ['value' => ['key' => \Illuminate\Support\Facades\Crypt::encryptString('k'), 'from' => 'k@k.test', 'name' => 'KDTC']]);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['messageId' => 'x'], 201)]);
        $this->postJson("/api/partners/$id/approve", ['centre' => 'KDTC Chunya', 'is_open' => true])->assertOk();
        $this->postJson("/api/partners/$id/approve", ['centre' => 'KDTC Chunya', 'is_open' => true])->assertStatus(409);
        $this->assertSame(1, Centre::where('name', 'KDTC Chunya')->where('church', 'Kanisa la Neema')->count());
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r['messageVersions'][0]['to'][0]['email'] === 'asha@church.test' && ! str_contains($r['htmlContent'], 'Wasifu wangu'));
        $this->deleteJson("/api/partners/$id")->assertOk();
        $this->assertSame(1, Centre::where('name', 'KDTC Chunya')->count());
    }

    public function test_policies_have_a_draft_that_the_administrator_can_replace(): void
    {
        $this->assertStringContainsString('## 1.', $this->getJson('/api/public/legal/privacy')->assertOk()->json('sw'));
        $this->getJson('/api/public/legal/other')->assertNotFound();
        $this->putJson('/api/settings/legal/terms', ['sw' => 'A', 'en' => 'B'])->assertUnauthorized();
        $this->actingAs($this->person('admin'))->putJson('/api/settings/legal/terms', ['sw' => 'Mpya', 'en' => ''])->assertJsonValidationErrors('en');
        $this->putJson('/api/settings/legal/terms', ['sw' => 'Mpya', 'en' => 'New'])->assertOk();
        $this->getJson('/api/public/legal/terms')->assertJsonPath('sw', 'Mpya');
        $this->putJson('/api/settings/legal/terms', ['sw' => null, 'en' => null])->assertOk();
        $this->assertStringContainsString('## 1.', $this->getJson('/api/public/legal/terms')->json('en'));
        $this->putJson('/api/settings/contact', ['phone' => '12', 'lines' => [], 'map' => 'javascript:alert(1)'])->assertJsonValidationErrors('map');
        $this->putJson('/api/settings/contact', ['lines' => [['topic' => 'giving', 'phone' => '0755000444', 'call' => false, 'whatsapp' => false]]])->assertJsonValidationErrors('lines.0.phone');
        $this->putJson('/api/settings/contact', ['lines' => [], 'week' => [null, ['08:00', '07:00'], null, null, null, null, null]])->assertJsonValidationErrors('week.1.1');
        $this->putJson('/api/settings/contact', ['lines' => [], 'week' => [null, ['08:00', '17:00'], null, null, null, null, null]])->assertOk()->assertJsonPath('state.public.contact.week.1', ['08:00', '17:00'])->assertJsonPath('state.public.contact.week.0', null);
        $this->putJson('/api/settings/contact', ['phone' => '0755000333', 'address' => 'Mbeya', 'lines' => [['topic' => 'giving', 'name' => 'Asha', 'phone' => '0755000444', 'call' => true, 'whatsapp' => false]]])->assertOk()->assertJsonPath('state.public.contact.phone', '+255755000333');
        auth()->logout();
        $this->getJson('/api/state')->assertJsonPath('state.public.contact.lines.0.phone', '+255755000444');
    }

    public function test_weekly_sessions_are_added_moved_and_ended(): void
    {
        $admin = $this->person('admin');
        $asha = $this->person();
        $day = now()->addDays(2);
        $form = ['weekday' => $day->dayOfWeek, 'start_time' => '18:00', 'title_sw' => 'Maombi', 'place_sw' => 'Kituoni'];
        $this->actingAs($asha)->postJson('/api/weekly', $form)->assertForbidden();
        $this->actingAs($admin)->postJson('/api/weekly', ['weekday' => 7] + $form)->assertJsonValidationErrors('weekday');
        $this->postJson('/api/weekly', $form)->assertOk();
        $s = \App\Models\WeeklySession::where('title_sw', 'Maombi')->first();
        $this->assertSame(['Maombi', 53], [$s->title_en, $s->activities()->count()]);
        $this->assertSame(1, Notice::where('user_id', $asha->id)->where('text_sw', 'like', 'Kipindi kipya%')->count());

        // one past day with attendance, one coming day someone will attend, and one with its own name
        $past = Activity::create(['title_sw' => 'Maombi', 'title_en' => 'Maombi', 'starts_on' => $day->copy()->subWeek()->toDateString(), 'weekly_session_id' => $s->id]);
        $past->people()->attach($asha->id, ['attended' => true]);
        [$first, $second] = $s->activities()->where('starts_on', '>=', now()->toDateString())->orderBy('starts_on')->limit(2)->get();
        $first->people()->attach($asha->id, ['going' => true]);
        $second->update(['title_sw' => 'Mkesha']);
        $this->putJson("/api/weekly/{$s->id}", ['weekday' => $day->copy()->addDay()->dayOfWeek, 'title_sw' => 'Maombi ya jioni'] + $form)->assertOk();
        $this->assertSame([$day->copy()->addDay()->toDateString(), 'Maombi ya jioni', 1], [$first->fresh()->starts_on, $first->fresh()->title_sw, $first->people()->count()]);
        $this->assertSame(['Mkesha', 'Maombi'], [$second->fresh()->title_sw, $past->fresh()->title_sw]);

        $this->deleteJson("/api/weekly/{$s->id}")->assertOk();
        $this->assertSame([$past->id], $s->activities()->pluck('id')->all());
        $this->assertFalse(collect($this->getJson('/api/public/programmes')->json('weekly'))->contains('title_sw', 'Maombi ya jioni'));
        app(\App\Services\WeeklySchedule::class)->fill(0, 371);
        $this->assertSame(1, $s->activities()->count());
        $this->putJson("/api/weekly/{$s->id}", $form)->assertNotFound();
    }

    public function test_member_details_are_asked_and_kept_private(): void
    {
        $form = ['name' => 'Mgeni', 'phone' => '0755123123', 'region' => 'Mbeya', 'church' => 'K', 'password' => 'secret-123', 'agree' => true];
        $about = ['profession' => 'Mwalimu', 'children' => 0, 'district' => 'Ubungo', 'ward' => 'Sinza', 'street' => 'Sinza A', 'baptised' => 'yes', 'church_role' => 'sina', 'needs' => ['word'], 'free' => ['sunday'], 'heard' => 'friend', 'saved' => 'no', 'saved_ready' => 'yes', 'gender' => 'male', 'age_group' => 'u18', 'marital' => 'single', 'education' => 'secondary', 'work' => 'student'];
        $this->postJson('/api/register', $form)->assertJsonValidationErrors(['gender', 'age_group', 'marital', 'education', 'work', 'saved', 'profession', 'children', 'district', 'ward', 'street', 'baptised', 'church_role', 'needs', 'free', 'heard', 'contact_name', 'contact_phone']);
        $this->postJson('/api/register', $form + $about)->assertJsonValidationErrors(['contact_name', 'contact_phone']);
        $this->postJson('/api/register', $form + ['contact_name' => 'Mama', 'contact_phone' => '12'] + $about)->assertJsonValidationErrors('contact_phone');
        $this->assertSame(0, User::where('name', 'Mgeni')->count());   // nothing half saved
        $this->postJson('/api/register', $form + ['contact_name' => 'Mama', 'contact_phone' => '0755000999', 'needs' => ['word', 'purpose']] + $about)->assertOk()->assertJsonPath('state.me.about.needs', ['word', 'purpose'])->assertJsonPath('state.me.about.saved_ready', 'yes');
        $this->assertSame(1, \App\Models\FollowUp::where('reason', 'salvation')->count());
        $this->putJson('/api/about/salvation', ['saved' => 'yes', 'saved_when' => now()->format('Y-m')])->assertOk();   // while waiting for approval

        $asha = $this->person('member', ['name' => 'Asha']);
        $this->actingAs($asha)->putJson('/api/about', ['gender' => 'x'] + $about)->assertJsonValidationErrors('gender');
        $this->putJson('/api/about', ['gender' => 'female', 'age_group' => '25-34', 'profession' => 'Mwalimu', 'user_id' => 1, 'contact_name' => 'Mama', 'contact_phone' => '0755000999'] + $about)->assertOk()->assertJsonPath('state.me.about.profession', 'Mwalimu');
        $this->getJson('/api/members/details')->assertForbidden();
        $this->putJson("/api/members/{$asha->id}/details", $about)->assertForbidden();
        $admin = $this->person('admin');
        $this->actingAs($admin)->getJson('/api/members/details')->assertOk()->assertJsonPath("details.{$asha->id}.work", 'student');
        $this->putJson("/api/members/{$asha->id}/details", ['work' => 'business'])->assertOk();
        $this->assertSame(['business', 'female'], array_values($asha->details()->first()->only(['work', 'gender'])));   // what was not sent stays
        $csv = $this->get('/export/members.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Mwanamke', $csv);
        $this->assertStringContainsString('Marital status', $csv);
        $asha->delete();
        $this->assertSame(1, \App\Models\MemberDetail::count());
    }

    public function test_salvation_is_asked_apart_and_the_care_team_is_told(): void
    {
        [$admin, $asha] = [$this->person('admin'), $this->person('member', ['name' => 'Asha'])];
        $this->assertStringContainsString('Warumi 10:9-10', $this->getJson('/api/public/legal/salvation')->assertOk()->json('sw'));
        $about = ['profession' => 'Mwalimu', 'children' => 0, 'district' => 'Ubungo', 'ward' => 'Sinza', 'street' => 'Sinza A', 'baptised' => 'yes', 'church_role' => 'sina', 'needs' => ['word'], 'free' => ['sunday'], 'heard' => 'friend', 'contact_name' => 'Mama', 'contact_phone' => '0755000999', 'gender' => 'female', 'age_group' => '25-34', 'marital' => 'single', 'education' => 'degree', 'work' => 'student'];
        $this->actingAs($asha)->putJson('/api/about', ['saved' => 'yes'] + $about)->assertOk()->assertJsonPath('state.me.about.saved', null);   // not from this form
        $put = fn (array $d) => $this->actingAs($asha)->putJson('/api/about/salvation', $d);
        $put(['saved' => 'yes'])->assertJsonValidationErrors('saved_when');
        $put(['saved' => 'yes', 'saved_when' => (now()->year + 1).''])->assertJsonValidationErrors('saved_when');
        $put(['saved' => 'yes', 'saved_when' => '2015-13'])->assertJsonValidationErrors('saved_when');
        $put(['saved' => 'no'])->assertJsonValidationErrors('saved_ready');
        $told = fn () => Notice::where('user_id', $admin->id)->where('page', 'care')->count();
        $put(['saved' => 'no', 'saved_ready' => 'not_yet'])->assertOk();
        $this->assertSame(0, $told());
        $put(['saved' => 'no', 'saved_ready' => 'yes'])->assertOk();
        $put(['saved' => 'no', 'saved_ready' => 'yes'])->assertOk();
        $this->assertSame([1, 1], [$told(), \App\Models\FollowUp::where('reason', 'salvation')->count()]);
        $put(['saved' => 'yes', 'saved_when' => now()->format('Y-m')])->assertOk()->assertJsonPath('state.me.about.saved_ready', null);
        $this->assertSame([2, 1], [$told(), \App\Models\FollowUp::where('reason', 'salvation')->count()]);
        $put(['saved' => 'yes', 'saved_when' => '2015'])->assertOk();
        $this->putJson('/api/about', $about)->assertOk()->assertJsonPath('state.me.about.saved_when', '2015');   // the other form leaves it alone
        $this->actingAs($admin)->putJson("/api/members/{$asha->id}/details", ['saved' => 'no'])->assertOk();
        $this->assertSame('yes', $asha->details()->first()->saved);
    }

    public function test_administrator_changes_the_questions_and_the_public_words(): void
    {
        $admin = $this->person('admin');
        $asha = $this->person();
        $about = ['profession' => 'Mwalimu', 'children' => 0, 'district' => 'Ubungo', 'ward' => 'Sinza', 'street' => 'Sinza A', 'baptised' => 'yes', 'church_role' => 'sina', 'needs' => ['word'], 'free' => ['sunday'], 'heard' => 'friend', 'contact_name' => 'Mama', 'contact_phone' => '0755000999', 'gender' => 'female', 'age_group' => '25-34', 'marital' => 'single', 'education' => 'degree', 'work' => 'casual'];
        $this->actingAs($asha)->putJson('/api/about', $about)->assertOk();
        $this->putJson('/api/settings/about', [])->assertForbidden();
        $this->putJson('/api/settings/front', [])->assertForbidden();
        $all = collect($this->getJson('/api/state')->json('state.public.about'))->map(fn ($q) => ['sw' => $q['sw'], 'en' => $q['en'], 'ask' => ($q['need'] ?? false) ? 'need' : 'free'] + (isset($q['options']) ? ['options' => collect($q['options'])->map(fn ($o, $k) => ['key' => $k, 'sw' => $o[0], 'en' => $o[1]])->values()->all()] : []))->all();
        $all['work']['sw'] = 'Unafanya kazi gani?';
        $all['work']['options'][4]['off'] = true;   // casual, which Asha gave
        $all['work']['options'][] = ['sw' => 'Udereva', 'en' => 'Driving'];
        $all['marital']['ask'] = 'off';
        $all['heard']['ask'] = 'free';
        $all['contact_name']['ask'] = 'off';        // always asked of someone under 18
        $this->actingAs($admin)->putJson('/api/settings/about', ['questions' => $all])->assertOk();
        $now = $this->getJson('/api/state')->json('state.public.about');
        $new = array_key_last($now['work']['options']);
        $this->assertSame(['Unafanya kazi gani?', ['casual'], ['Udereva', 'Driving'], true, false], [$now['work']['sw'], $now['work']['hide'], $now['work']['options'][$new], $now['marital']['off'], $now['contact_name']['off'] ?? false]);
        $this->actingAs($asha)->putJson('/api/about', ['heard' => null, 'profession' => null] + $about)->assertJsonValidationErrors('profession')->assertJsonMissingValidationErrors('heard')->assertJsonMissingValidationErrors(['marital', 'work']);
        $this->putJson('/api/about', ['work' => $new] + $about)->assertOk()->assertJsonPath('state.me.about.work', $new)->assertJsonPath('state.me.about.marital', 'single');
        $this->assertStringContainsString('Udereva', $this->actingAs($admin)->get('/export/members.csv')->streamedContent());
        foreach ($all['gender']['options'] as &$o) {
            $o['off'] = true;
        }
        unset($o);
        $this->putJson('/api/settings/about', ['questions' => $all])->assertJsonValidationErrors('questions.gender.options');
        $this->putJson('/api/settings/about', ['restore' => true])->assertOk()->assertJsonPath('state.public.about.work.sw', 'Aina ya kazi');

        $front = config('front');
        $front['title']['sw'] = 'Karibu KDTC';
        $front['services']['growth']['off'] = true;
        $this->putJson('/api/settings/front', $front)->assertOk()->assertJsonPath('state.public.front.title.sw', 'Karibu KDTC')->assertJsonPath('state.public.front.services.growth.off', true);
        $this->putJson('/api/settings/front', ['restore' => true])->assertOk()->assertJsonPath('state.public.front.title.sw', config('front.title.sw'));
        $this->putJson('/api/settings/legal/prayer', ['sw' => 'Sala mpya', 'en' => 'New prayer'])->assertOk();
        $this->getJson('/api/public/legal/prayer')->assertJsonPath('sw', 'Sala mpya');
    }

    public function test_places_are_complete_enough_and_kept(): void
    {
        $files = glob(public_path('places/*.json'));
        $this->assertCount(31, $files);
        $dar = json_decode(file_get_contents(public_path('places/dar-es-salaam.json')), true);
        $this->assertSame(['Ilala', 'Kigamboni', 'Kinondoni', 'Temeke', 'Ubungo'], array_keys($dar));
        $this->assertContains('Sinza A', $dar['Ubungo']['Sinza']);
        $asha = $this->person();
        $this->actingAs($asha)->putJson('/api/profile', ['name' => 'Asha', 'phone' => $asha->phone, 'region' => 'Mbeya', 'district' => 'Chunya', 'ward' => 'Itewe', 'street' => 'Chunya Mjini'])->assertOk()->assertJsonPath('state.me.region', 'Mbeya')->assertJsonPath('state.me.about.ward', 'Itewe');
        $this->actingAs($this->person('admin'))->putJson("/api/members/{$asha->id}/details", ['region' => 'Pwani', 'district' => 'Kibaha', 'ward' => 'Tumbi', 'street' => 'X'])->assertOk();
        $this->assertSame(['Pwani', 'Kibaha'], [$asha->fresh()->region, $asha->details()->first()->district]);
    }

    public function test_member_can_show_the_photo_on_an_approved_testimony(): void
    {
        $asha = $this->person();
        $asha->update(['photo_version' => 5]);
        $t = \App\Models\Testimony::create(['user_id' => $asha->id, 'title' => 'T', 'body' => 'B', 'category' => 'purpose', 'name_display' => 'first', 'public_consent' => true, 'show_photo' => false, 'status' => 'approved', 'on_public_page' => true]);
        $admin = $this->person('admin');
        $this->actingAs($admin)->postJson("/api/testimonies/{$t->id}/show-photo", ['show' => true])->assertForbidden();
        $this->actingAs($asha)->postJson("/api/testimonies/{$t->id}/show-photo", ['show' => true])->assertOk()->assertJsonPath('state.public.testimonies.0.photo', null);
        $this->actingAs($admin)->postJson("/api/testimonies/{$t->id}/photo")->assertOk();
        $this->assertTrue($t->fresh()->photoApproved());
        $this->actingAs($asha)->postJson("/api/testimonies/{$t->id}/show-photo", ['show' => false])->assertOk();
        $this->assertFalse($t->fresh()->photoApproved());
        $this->assertSame('approved', $t->fresh()->status);
    }

    public function test_about_page_is_public_and_only_an_administrator_changes_it(): void
    {
        $info = $this->getJson('/api/public/info')->assertOk()->assertJsonCount(7, 'info.training')->assertJsonPath('photo', null)->json('info');
        $info['mission']['sw'] = 'Mpya';
        $info['work'] = [];
        $this->actingAs($this->person())->putJson('/api/settings/info', $info)->assertForbidden();
        $this->actingAs($this->person('admin'))->putJson('/api/settings/info', ['story' => ['sw' => '', 'en' => 'x']] + $info)->assertJsonValidationErrors('story.sw');
        $this->putJson('/api/settings/info', $info)->assertOk();
        $this->getJson('/api/public/info')->assertJsonPath('info.mission.sw', 'Mpya')->assertJsonPath('info.work', [])->assertJsonPath('own', true);
        $this->postJson('/api/settings/founder-photo', ['image' => 'data:image/jpeg;base64,AAAA'])->assertJsonValidationErrors('image');
        $im = imagecreatetruecolor(72, 90); ob_start(); imagejpeg($im); $jpg = ob_get_clean();
        $this->postJson('/api/settings/founder-photo', ['image' => 'data:image/jpeg;base64,'.base64_encode($jpg)])->assertOk();
        $this->get('/photos/founder')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringStartsWith('/photos/founder', $this->getJson('/api/public/leaders')->json('leaders.0.photo'));
        $this->putJson('/api/settings/info', ['restore' => true])->assertOk();
        $this->getJson('/api/public/info')->assertJsonPath('own', false)->assertJsonCount(6, 'info.work');
    }

    public function test_leaders_on_the_public_page(): void
    {
        $this->getJson('/api/public/leaders')->assertOk()->assertJsonCount(1, 'leaders');
        $new = ['name' => 'Mch. Neema', 'role_sw' => 'Mratibu', 'bio_sw' => 'Anaratibu.', 'shown' => true, 'team' => 'leadership'];
        $this->actingAs($this->person())->postJson('/api/settings/leaders', $new)->assertForbidden();
        $this->actingAs($this->person('admin'))->postJson('/api/settings/leaders', ['image' => 'x'] + $new)->assertJsonValidationErrors('image');
        $this->postJson('/api/settings/leaders', ['team' => 'x'] + $new)->assertJsonValidationErrors('team');
        $im = imagecreatetruecolor(60, 75); ob_start(); imagejpeg($im); $jpg = ob_get_clean();
        $this->postJson('/api/settings/leaders', ['image' => 'data:image/jpeg;base64,'.base64_encode($jpg)] + $new)->assertOk();
        $neema = \App\Models\Leader::where('name', 'Mch. Neema')->first();
        $this->assertSame('Mratibu', $neema->role_en);
        $this->postJson("/api/settings/leaders/{$neema->id}/up")->assertOk();
        $this->deleteJson('/api/settings/leaders/'.\App\Models\Leader::where('is_head', true)->value('id'))->assertForbidden();
        $list = $this->getJson('/api/public/leaders')->assertJsonPath('leaders.0.is_head', true)->assertJsonPath('leaders.1.name', 'Mch. Neema')->assertJsonMissingPath('leaders.1.photo_version')->json('leaders');
        $this->get($list[1]['photo'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->putJson("/api/settings/leaders/{$neema->id}", ['shown' => false] + $new)->assertOk();
        $this->assertNotNull($neema->fresh()->photo_version);
        auth()->logout();
        $this->getJson('/api/public/leaders')->assertJsonCount(1, 'leaders');
        $this->get("/photos/leaders/{$neema->id}")->assertNotFound();
    }

    public function test_partner_church_is_shown_with_its_results(): void
    {
        $im = imagecreatetruecolor(40, 40); ob_start(); imagejpeg($im); $logo = ob_get_clean();
        $row = \App\Models\PartnerApplication::create(['church' => 'Kanisa la Neema', 'denomination' => 'JCAC', 'members' => 120, 'region' => 'Mbeya', 'district' => 'Chunya', 'ward' => 'Itewe', 'pastor' => 'P', 'pastor_phone' => '1', 'contact_name' => 'A', 'contact_role' => 'K', 'contact_phone' => '2', 'students' => 3, 'seats' => 5, 'facilitators' => 1, 'equipment' => [], 'days' => 'J', 'start_on' => '2027-01-01', 'reason' => 'x', 'may_show' => true, 'logo' => base64_encode($logo)]);
        $this->getJson("/api/partners/{$row->id}/logo")->assertUnauthorized();
        $this->actingAs($this->person('admin'))->getJson('/api/partners')->assertJsonPath('rows.0.has_logo', true)->assertJsonMissingPath('rows.0.logo');
        $this->postJson("/api/partners/{$row->id}/approve", ['centre' => 'KDTC Chunya', 'is_open' => true, 'show' => true])->assertOk();
        $centre = Centre::where('name', 'KDTC Chunya')->first();
        $a = $this->person(); $a->update(['centre_id' => $centre->id, 'weeks_completed' => 8, 'completed_on' => '2026-12-01']);
        $b = $this->person(); $b->update(['weeks_completed' => 2]);
        \App\Models\StudyClass::create(['name' => 'D', 'centre_id' => $centre->id, 'starts_on' => '2026-10-01', 'is_open' => true])->students()->attach([$a->id, $b->id]);
        $got = $this->getJson('/api/public/partners')->assertOk()->assertJsonPath('partners.0.trained', 2)->assertJsonPath('partners.0.graduated', 1)->assertJsonPath('partners.0.classes', 1)->assertJsonPath('partners.0.place', 'Chunya, Mbeya')->assertJsonMissingPath('partners.0.contact')->json('partners.0');
        $this->get($got['logo'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $edit = ['church' => 'Kanisa la Neema', 'trained_before' => 10, 'graduated_before' => 4, 'on_public_page' => true, 'quote_sw' => 'Asante', 'kind' => 'organisation', 'umbrella' => 'cct'];
        $this->putJson("/api/partners/profiles/{$centre->id}", $edit)->assertJsonValidationErrors('quote_by');
        $this->putJson("/api/partners/profiles/{$centre->id}", ['quote_by' => 'Mch. Juma'] + $edit)->assertOk();
        $this->getJson('/api/public/partners')->assertJsonPath('total.trained', 12)->assertJsonPath('total.graduated', 5);
        $this->putJson("/api/partners/profiles/{$centre->id}", ['quote_by' => 'J', 'on_public_page' => false] + $edit)->assertOk();
        auth()->logout();
        $this->getJson('/api/public/partners')->assertJsonCount(0, 'partners');
        $this->get($got['logo'])->assertNotFound();
        $this->actingAs($this->person())->getJson('/api/partners/profiles')->assertForbidden();
    }

    public function test_an_appointed_leader_fills_in_their_own_public_profile(): void
    {
        $asha = $this->person();
        $admin = $this->person('admin');
        $treasurer = \App\Models\Leadership::where('key', 'treasurer')->first();
        $this->actingAs($asha)->getJson('/api/my-public-profile')->assertForbidden();
        $this->actingAs($admin)->putJson("/api/members/{$asha->id}/leadership", ['leadership_id' => $treasurer->id, 'position' => 'member', 'team' => 'leadership'])->assertOk();
        $row = \App\Models\Leader::where('user_id', $asha->id)->first();
        $this->assertSame([$treasurer->name_sw, 'leadership'], [$row->role_sw, $row->team]);
        $names = fn () => collect($this->getJson('/api/public/leaders')->json('leaders'))->pluck('name');
        $this->assertNotContains($row->name, $names());
        $this->putJson("/api/settings/leaders/{$row->id}", ['name' => $row->name, 'role_sw' => 'Mhazini', 'shown' => false])->assertOk();
        $this->assertTrue($row->fresh()->shown);
        $this->postJson("/api/settings/leaders/{$row->id}/remind")->assertOk();
        $this->actingAs($asha->fresh())->putJson('/api/my-public-profile', ['name' => 'Dada Asha', 'bio_sw' => 'Anahudumu.', 'agreed' => true, 'role_sw' => 'Askofu'])->assertOk();
        $this->assertSame('Mhazini', $row->fresh()->role_sw);
        $this->assertContains('Dada Asha', $names());
        $this->assertSame(1, Notice::where('user_id', $admin->id)->where('page', 'site')->count());
        $this->actingAs($admin)->putJson("/api/members/{$asha->id}/leadership", ['leadership_id' => null, 'position' => 'member'])->assertOk();
        $this->assertNotContains('Dada Asha', $names());
    }

    public function test_a_meeting_link_leaves_the_server_only_at_its_time(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-07 19:00'));   // a Thursday
        $admin = $this->person('admin'); $asha = $this->person(); $other = $this->person();
        $link = 'https://meet.example.org/zqxv';
        $w = ['weekday' => 4, 'start_time' => '20:30', 'title_sw' => 'Mtandaoni', 'place_sw' => 'Mtandaoni'];
        $this->actingAs($admin)->postJson('/api/weekly', ['meeting_url' => 'http://x.org'] + $w)->assertJsonValidationErrors('meeting_url');
        $this->postJson('/api/weekly', ['meeting_url' => $link] + $w)->assertOk();
        $class = \App\Models\StudyClass::create(['name' => 'Darasa', 'starts_on' => '2027-01-07', 'is_open' => true, 'enrolling' => true]);
        $class->students()->attach($asha->id);
        $class_form = ['name' => 'Darasa', 'starts_on' => '2027-01-07', 'is_open' => true, 'enrolling' => true];
        $this->putJson("/api/classes/{$class->id}", $class_form + ['meeting_url' => "$link-d"])->assertJsonValidationErrors('start_time');
        $this->putJson("/api/classes/{$class->id}", $class_form + ['meeting_url' => "$link-d", 'start_time' => '21:00'])->assertOk();
        $see = fn ($u) => $this->actingAs($u)->getJson('/api/state')->assertOk();
        $this->assertStringContainsString('zqxv', $see($admin)->getContent());
        // Before the time: the hour is known, the link is not.
        foreach (['/api/state', '/api/classes', '/api/public/classes'] as $url) {
            $this->assertStringNotContainsString('zqxv', $this->actingAs($asha)->getJson($url)->getContent());
        }
        $see($asha)->assertJsonCount(2, 'state.meetings')->assertJsonPath('state.meetings.0.meeting.live', false)->assertJsonPath('state.meetings.0.meeting.url', null);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-07 21:00'));
        $mark = $see($asha)->assertJsonPath('state.meetings.0.meeting.url', $link)->assertJsonPath('state.meetings.1.meeting.url', "$link-d")->json('state.meetings.0.meeting.mark');
        $this->postJson("/api/{$mark[0]}", $mark[1])->assertOk()->assertJsonPath('state.meetings.0.meeting.mark', null);
        $see($other)->assertJsonCount(1, 'state.meetings');
        $this->assertStringNotContainsString('zqxv-d', $this->getJson('/api/classes')->getContent());
        // One week with its own link and time.
        $this->actingAs($admin)->putJson("/api/classes/{$class->id}/weeks/1", ['held_on' => '2027-01-07', 'meeting_url' => 'https://zoom.example.org/zqxv1', 'start_time' => '20:45'])->assertOk();
        $this->actingAs($asha)->getJson('/api/classes')->assertJsonPath('classes.0.weeks.0.meeting.url', 'https://zoom.example.org/zqxv1')->assertJsonMissingPath('classes.0.weeks.0.own_link')->assertJsonPath('classes.0.meeting_url', null);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-08 00:50'));
        $see($asha)->assertJsonCount(0, 'state.meetings');
        auth()->logout();
        $this->assertStringNotContainsString('zqxv', $this->getJson('/api/public/programmes')->assertJsonPath('weekly.0.online', fn ($x) => is_bool($x))->getContent());
    }

    public function test_an_organisation_requests_a_training_on_a_topic(): void
    {
        $admin = $this->person('admin');
        $form = ['purpose' => 'training', 'kind' => 'organisation', 'umbrella' => 'other', 'church' => 'Taasisi ya Amani', 'members' => 80, 'region' => 'Mbeya', 'district' => 'Chunya', 'ward' => 'Itewe', 'pastor' => 'J', 'pastor_phone' => '0755000111', 'contact_name' => 'Asha', 'contact_role' => 'Katibu', 'contact_phone' => '0755000222',
            'students' => 30, 'equipment' => [], 'days' => 'Jumamosi', 'start_on' => now()->addMonth()->toDateString(), 'reason' => 'Kukua', 'authorised' => true, 'agree' => true];
        $this->postJson('/api/public/partners', $form)->assertJsonValidationErrors(['topic', 'umbrella_name'])->assertJsonMissingValidationErrors(['seats', 'denomination']);
        $this->postJson('/api/public/partners', ['purpose' => 'partner'] + $form)->assertJsonValidationErrors(['seats', 'facilitators']);
        $this->postJson('/api/public/partners', ['kind' => 'person'] + $form)->assertJsonValidationErrors('kind');
        $form = ['umbrella' => 'bakwata', 'topic' => 'Darasa la uongozi'] + $form;
        $this->postJson('/api/public/partners', $form)->assertOk()->assertJsonPath('number', 'KDTC-T-001');
        $this->postJson('/api/public/partners', $form)->assertJsonValidationErrors('church');
        $this->postJson('/api/public/partners', ['topic' => 'Uinjilisti'] + $form)->assertOk();
        $before = Centre::count();
        $this->actingAs($admin)->postJson('/api/partners/1/approve', ['note' => 'Tarehe 5'])->assertOk();
        $this->assertSame($before, Centre::count());
        $this->getJson('/api/partners')->assertJsonPath('rows.1.status', 'approved')->assertJsonPath('rows.1.umbrella', 'bakwata');
    }

    public function test_classes_follow_the_date_and_time_by_themselves(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-03-01 09:00'));
        $admin = $this->person('admin'); $asha = $this->person();
        $class = \App\Models\StudyClass::create(['name' => 'Darasa', 'starts_on' => '2027-03-01', 'start_time' => '16:00', 'is_open' => true, 'enrolling' => true]);
        $class->students()->attach($asha->id);
        $asha->update(['weeks_completed' => 7]);
        $week = fn (int $n) => $class->weeks()->where('week', $n)->first();
        $told = fn () => Notice::where('user_id', $asha->id)->where('page', 'classes')->orderByDesc('id')->value('text_sw');
        $this->actingAs($asha)->getJson('/api/state')->assertJsonPath('state.meetings.0.meeting.live', false)->assertJsonPath('state.meetings.0.meeting.online', false);
        $this->assertFalse($week(1)->isActive());
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-03-01 16:00'));
        $this->getJson('/api/state')->assertJsonPath('state.meetings.0.meeting.live', true)->assertJsonPath('state.meetings.0.meeting.url', null);
        $this->assertTrue($week(1)->isActive());
        $this->assertStringStartsWith('Darasa linaendelea sasa, wiki ya 1', $told());
        $this->getJson('/api/state');
        $this->assertSame(1, Notice::where('user_id', $asha->id)->where('page', 'classes')->count());
        // Closed on its day: it has ended, and the clock does not open it again.
        $this->actingAs($admin)->postJson("/api/classes/{$class->id}/weeks/1/activate", ['active' => false])->assertOk();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-03-09 10:00'));
        $this->getJson('/api/public/classes')->assertJsonPath('classes.0.weeks.0.ended', true)->assertJsonPath('classes.0.weeks.1.active', true)->assertJsonPath('classes.0.weeks.2.active', false);
        $this->assertStringContainsString('wiki ya 2 imefunguliwa', mb_strtolower($told()));   // seen a day late, so not "now"
        // The day after the last week.
        $this->passes($asha, $class->id);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-05-04 00:01'));
        $this->getJson('/api/public/classes')->assertJsonCount(0, 'classes')->assertJsonCount(1, 'finished');
        $this->assertFalse($class->fresh()->is_open);
        $this->assertNotNull($asha->fresh()->completed_on);
        $this->putJson("/api/classes/{$class->id}", ['name' => 'Darasa', 'starts_on' => '2027-03-01', 'start_time' => '16:00', 'is_open' => true])->assertOk();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-05-05 00:01'));
        $this->getJson('/api/state');
        $this->assertTrue($class->fresh()->is_open);   // opened again by a person
    }

    public function test_admin_writes_long_words_for_programmes(): void
    {
        $w = \App\Models\WeeklySession::running()->first();
        $a = Activity::upcoming()->where('is_public', true)->whereNull('weekly_session_id')->first();
        $long = str_repeat('Neno la Mungu. ', 700);
        $this->actingAs($this->person('member'))->putJson("/api/programmes/weekly/{$w->id}", ['about_sw' => 'x'])->assertForbidden();
        $this->actingAs($this->person('admin'));
        $this->putJson("/api/programmes/weekly/{$w->id}", ['about_sw' => $long, 'about_en' => null, 'coordinator' => 'Neema'])->assertOk();
        $this->assertSame([trim($long), trim($long), $w->start_time], array_values($w->fresh()->only(['about_sw', 'about_en', 'start_time'])));
        $this->putJson("/api/programmes/activity/{$a->id}", ['about_sw' => "## Kichwa\n- moja", 'about_en' => 'Words', 'details_sw' => 'Fupi', 'details_en' => 'Short'])->assertOk();
        $this->assertSame(['Words', 'Fupi', $a->starts_on], array_values($a->fresh()->only(['about_en', 'details_sw', 'starts_on'])));
        $c = \App\Models\StudyClass::create(['name' => 'Safari', 'starts_on' => now()->addWeek()->toDateString(), 'is_open' => true, 'enrolling' => true]);
        $this->putJson("/api/programmes/activity/{$a->id}", ['study_class_id' => $c->id])->assertOk();
        $class = fn () => collect($this->getJson('/api/public/programmes')->json('special'))->firstWhere('id', $a->id)['class'];
        $this->assertSame($c->id, $class()['id']);
        $c->update(['is_open' => false]);   // a class that ended is not offered
        $this->assertNull($class());
        $this->putJson("/api/programmes/activity/{$a->id}", ['study_class_id' => $c->id])->assertJsonValidationErrors('study_class_id');
        $this->putJson("/api/programmes/activity/{$a->id}", ['about_sw' => str_repeat('a', 12001)])->assertJsonValidationErrors('about_sw');
    }

    public function test_programmes_have_a_page_and_visitors_sign_up_through_membership(): void
    {
        $admin = $this->person('admin');
        $im = imagecreatetruecolor(64, 36); ob_start(); imagejpeg($im); $jpg = 'data:image/jpeg;base64,'.base64_encode(ob_get_clean());
        $form = ['title' => 'Kambi', 'details' => 'Fupi', 'about' => 'Ndefu', 'starts_on' => now()->addMonth()->toDateString(), 'department_id' => \App\Models\Department::value('id'), 'is_public' => true, 'coordinator' => 'Dada Neema', 'coordinator_phone' => '0755000333', 'image' => $jpg];
        $this->actingAs($admin)->postJson('/api/activities', ['coordinator_phone' => '12'] + $form)->assertJsonValidationErrors('coordinator_phone');
        $this->postJson('/api/activities', ['image' => 'x'] + $form)->assertJsonValidationErrors('image');
        $this->postJson('/api/activities', $form)->assertOk();
        $id = \App\Models\Activity::where('title_sw', 'Kambi')->value('id');
        auth()->logout();
        $p = collect($this->getJson('/api/public/programmes')->assertOk()->json('special'))->firstWhere('id', $id);
        $this->assertSame(['Ndefu', 'Dada Neema', '+255755000333', false], [$p['about_sw'], $p['coordinator'], $p['coordinator_phone'], $p['going']]);
        $this->get($p['picture'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $new = $this->person('member', ['status' => 'pending', 'wants_activity_id' => $id]);
        $this->actingAs($admin)->postJson("/api/members/{$new->id}/approve")->assertOk();
        $this->assertTrue((bool) $new->fresh() && \Illuminate\Support\Facades\DB::table('activity_user')->where('user_id', $new->id)->where('activity_id', $id)->where('going', true)->exists());
        $this->assertNull($new->fresh()->wants_activity_id);
        $this->actingAs($new->fresh());
        $this->assertTrue(collect($this->getJson('/api/public/programmes')->json('special'))->firstWhere('id', $id)['going']);
        $this->actingAs($admin)->putJson("/api/activities/$id", ['image' => null, 'no_image' => true] + $form)->assertOk();
        $this->get($p['picture'])->assertNotFound();
    }

    public function test_a_training_or_programme_becomes_a_class_that_does_not_graduate_anyone(): void
    {
        $admin = $this->person('admin');
        $member = $this->person('member');
        $a = \App\Models\Activity::create(['title_sw' => 'Mahusiano na Familia', 'title_en' => 'Family', 'starts_on' => now()->addDays(3)->toDateString(), 'is_public' => true]);
        $this->actingAs($member)->getJson('/api/classes/sources')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/classes/sources')->assertOk()->assertJsonPath('programmes.0.id', $a->id)->assertJsonPath('training.1.name_sw', 'Darasa la uongozi');
        $new = ['name' => 'Familia', 'name_en' => 'Family', 'starts_on' => now()->toDateString(), 'start_time' => '00:00', 'is_open' => true, 'enrolling' => true, 'kind' => 'programme'];
        $this->postJson('/api/classes', $new + ['lessons' => 3])->assertJsonValidationErrors('activity_id');
        $this->postJson('/api/classes', $new + ['activity_id' => $a->id])->assertJsonValidationErrors('lessons');
        $this->postJson('/api/classes', $new + ['activity_id' => $a->id, 'lessons' => 3, 'every' => 2, 'topics' => ['Msamaha']])->assertOk();
        $class = \App\Models\StudyClass::latest('id')->first();
        $this->assertSame('Family', collect($this->getJson('/api/public/classes')->json('classes'))->firstWhere('id', $class->id)['name_en']);
        $this->assertSame($class->id, $a->fresh()->study_class_id);
        $this->assertSame([now()->toDateString(), now()->addDays(2)->toDateString(), now()->addDays(4)->toDateString()], $class->weeks->pluck('held_on')->all());

        // a member who took week 1 of the journey has not taken lesson 1 of this class
        $journey = \App\Models\StudyClass::create(['name' => 'Safari', 'starts_on' => now()->toDateString()]);
        $journey->students()->attach($member->id);
        $class->students()->attach($member->id);
        $this->putJson("/api/classes/{$journey->id}/week", ['week' => 1, 'ids' => [$member->id]])->assertOk();
        $mine = fn () => collect($this->actingAs($member)->getJson('/api/classes')->assertOk()->json('classes'))->firstWhere('id', $class->id);
        $this->assertSame([], $mine()['my_weeks']);
        $this->assertSame(['Msamaha', 'Somo la 2'], [$mine()['weeks'][0]['title_sw'], $mine()['weeks'][1]['title_sw']]);
        $this->postJson("/api/classes/{$class->id}/weeks/1/done", ['done' => true])->assertOk();
        $this->assertSame(1, \App\Http\Controllers\AttendanceController::unticked()->count());
        $lists = $this->actingAs($admin)->getJson('/api/attendance')->assertOk()->assertJsonPath('waiting.0.title_sw', 'Somo la 1: Msamaha')->json('lists');
        $list = collect($lists)->firstWhere('class', 'Familia');
        $this->assertFalse($list['people'][0]['came']);
        $this->postJson('/api/attendance', ['type' => 'class', 'id' => $list['id'], 'user_id' => $member->id, 'came' => true])->assertOk();
        $this->assertSame(0, \App\Http\Controllers\AttendanceController::unticked()->count());
        $this->assertSame([1], $mine()['my_weeks']);
        $this->assertSame(1, $member->fresh()->weeks_completed);

        // all lessons taken and the class ended: still no graduation
        foreach ([2, 3] as $n) {
            $this->actingAs($admin)->postJson("/api/classes/{$class->id}/weeks/$n/activate", ['active' => true])->assertOk();
            $this->putJson("/api/classes/{$class->id}/week", ['week' => $n, 'ids' => [$member->id]])->assertOk();
        }
        $this->assertDatabaseHas('notices', ['user_id' => $member->id, 'text_sw' => 'Somo la 2 limefunguliwa: Familia', 'text_en' => 'Lesson 2 is open: Family']);
        $edit = ['name' => 'Familia', 'starts_on' => $class->starts_on, 'start_time' => '00:00'];
        $this->putJson("/api/classes/{$class->id}", $edit + ['lessons' => 2])->assertJsonValidationErrors('lessons');
        $this->putJson("/api/classes/{$class->id}", $edit + ['lessons' => 5])->assertOk();
        $this->assertSame(5, $class->weeks()->count());
        $this->putJson("/api/classes/{$class->id}", $edit + ['lessons' => 4, 'is_open' => false])->assertOk();
        $this->assertSame([4, 1, null], [$class->weeks()->count(), $member->fresh()->weeks_completed, $member->fresh()->completed_on]);
        $this->putJson("/api/classes/{$journey->id}", ['name' => 'Safari', 'starts_on' => $journey->starts_on, 'lessons' => 2])->assertOk();
        $this->assertSame(10, $journey->weeks()->count());
        $this->getJson('/api/analytics/discipleship?from='.now()->subMonth()->toDateString().'&to='.now()->toDateString())->assertOk();
    }

    public function test_the_meeting_link_of_a_programme_opens_at_its_time_and_only_for_members(): void
    {
        $this->travelTo(now()->next('Thursday')->setTime(19, 0));
        $admin = $this->person('admin');
        $member = $this->person('member');
        \App\Models\WeeklySession::query()->delete();
        $w = \App\Models\WeeklySession::create(['weekday' => 4, 'start_time' => '20:30', 'title_sw' => 'Uanafunzi wa mtandaoni', 'title_en' => 'Online', 'place_sw' => 'Mtandaoni', 'place_en' => 'Online']);
        app(\App\Services\WeeklySchedule::class)->fill(0, 14);
        $url = 'https://meet.google.com/abc-defg-hij';
        $this->actingAs($member)->putJson("/api/programmes/weekly/{$w->id}", ['meeting_url' => $url])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/programmes/weekly/{$w->id}", ['meeting_url' => 'http://x.y'])->assertJsonValidationErrors('meeting_url');
        $this->putJson("/api/programmes/weekly/{$w->id}", ['meeting_url' => $url])->assertOk();
        $see = fn () => $this->getJson('/api/public/programmes')->assertOk();
        $this->assertSame($url, $see()->json('weekly.0.meeting_url'));
        $this->actingAs($member);
        $this->assertStringNotContainsString('abc-defg', $see()->assertJsonPath('weekly.0.meeting.live', false)->getContent());
        $this->travelTo(now()->setTime(20, 30));
        $see()->assertJsonPath('weekly.0.meeting.live', true)->assertJsonPath('weekly.0.meeting.url', $url)->assertJsonMissingPath('weekly.0.meeting_url');
        auth()->logout();
        $this->assertStringNotContainsString('abc-defg', $see()->assertJsonPath('weekly.0.meeting.live', true)->getContent());

        $a = \App\Models\Activity::create(['title_sw' => 'Kadosh', 'title_en' => 'Kadosh', 'starts_on' => now()->addMonth()->startOfMonth()->toDateString(), 'month_only' => true, 'is_public' => true]);
        $this->actingAs($admin)->putJson("/api/programmes/activity/{$a->id}", ['meeting_url' => $url])->assertJsonValidationErrors('meeting_url');
    }

    public function test_the_weeks_of_the_journey_have_pictures_in_both_languages(): void
    {
        $admin = $this->person('admin');
        $class = \App\Models\StudyClass::create(['name' => 'Safari', 'starts_on' => now()->toDateString()]);
        \App\Models\StudyClass::create(['name' => 'Nyingine', 'kind' => 'training', 'lessons' => 2, 'starts_on' => now()->subDay()->toDateString()]);
        $class->weeks()->where('week', 2)->update(['title' => 'Mada yangu']);
        $class->weeks()->where('week', 3)->update(['picture_version' => 5]);
        $rows = collect($this->getJson('/api/public/classes')->assertOk()->json('classes'))->keyBy('name');
        $weeks = $rows['Safari']['weeks'];
        $this->assertSame(['/weeks/sw-1.jpg', '/weeks/en-1.jpg', 'Genesis 1:27'], [$weeks[0]['picture'], $weeks[0]['picture_en'], $weeks[0]['verse_en']]);
        $this->assertNull($weeks[1]['picture']);                                  // another topic: the ready picture would say something else
        $this->assertStringContainsString('/picha/somo/', $weeks[2]['picture']);  // the teacher's own
        $this->assertNull($weeks[2]['picture_en']);
        $this->assertNull($rows['Nyingine']['weeks'][0]['picture']);
        foreach (range(1, 10) as $n) {
            $this->assertFileExists(public_path("weeks/sw-$n.jpg"));
            $this->assertFileExists(public_path("weeks/en-$n.jpg"));
        }
        $this->actingAs($admin)->getJson('/api/classes')->assertOk();
    }

    public function test_money_is_kept_in_accounts(): void
    {
        [$admin, $treasurer, $u] = [$this->person('admin'), $this->person('treasurer'), $this->person()];
        $fund = Fund::first();
        $pay = ['fund_id' => $fund->id, 'amount' => 50000, 'paid_on' => now()->toDateString()];
        $this->actingAs($u)->postJson('/api/contributions', $pay + ['method' => 'M-Pesa', 'reference' => 'OLD1'])->assertOk();   // before there were accounts
        $bank = ['name' => 'Benki A', 'method' => 'Bank', 'holder' => 'KDTC', 'number' => '0150', 'opening_balance' => 100000, 'opening_on' => now()->subDays(3)->toDateString(), 'for_giving' => true, 'is_open' => true];
        $this->postJson('/api/accounts', $bank)->assertForbidden();
        $this->actingAs($treasurer)->postJson('/api/accounts', $bank)->assertForbidden();
        $this->actingAs($admin)->postJson('/api/accounts', $bank)->assertOk();
        $this->postJson('/api/accounts', ['name' => 'M-Pesa Lipa', 'method' => 'M-Pesa', 'number' => '555', 'opening_balance' => 0] + $bank)->assertOk();
        $this->postJson('/api/accounts', ['name' => 'Sanduku', 'method' => 'Cash', 'opening_balance' => 0, 'opening_on' => now()->toDateString()])->assertOk();
        [$a, $m, $box] = \App\Models\Account::orderBy('id')->get()->all();
        // members see where to pay, never what is there
        $this->actingAs($u)->getJson('/api/state')->assertJsonCount(2, 'state.pay_to')->assertJsonMissingPath('state.accounts')->assertJsonMissingPath('state.pay_to.0.balance')->assertJsonMissingPath('state.pay_to.0.opening_balance');
        $this->getJson('/api/accounts')->assertForbidden();
        $this->postJson('/api/contributions', $pay + ['method' => 'M-Pesa', 'reference' => 'NEW1'])->assertJsonValidationErrors('account_id');
        $this->postJson('/api/contributions', $pay + ['account_id' => $m->id, 'reference' => 'NEW1'])->assertOk()->assertJsonPath('state.my_contributions.0.method', 'M-Pesa')->assertJsonPath('state.my_contributions.0.account_id', $m->id);
        $this->postJson('/api/contributions', $pay + ['method' => 'Cash'])->assertOk()->assertJsonPath('state.my_contributions.0.account_id', $box->id);
        // confirming the old one asks for its account; the treasurer may put the other right
        $id = fn ($ref) => Contribution::where('reference', $ref)->value('id');
        $this->actingAs($treasurer)->postJson('/api/contributions/'.$id('OLD1').'/confirm')->assertJsonValidationErrors('account_id');
        $this->postJson('/api/contributions/'.$id('OLD1').'/confirm', ['account_id' => $a->id])->assertOk();
        $this->postJson('/api/contributions/'.$id('NEW1').'/confirm')->assertOk();
        $this->assertSame([150000, 50000, 0], [$a->balance(), $m->balance(), $box->balance()]);
        // transfers
        $this->postJson('/api/account-moves', ['from_id' => $m->id, 'to_id' => $a->id, 'amount' => 60000, 'moved_on' => now()->toDateString()])->assertJsonValidationErrors('amount');
        $this->postJson('/api/account-moves', ['from_id' => $m->id, 'to_id' => $a->id, 'amount' => 20000, 'moved_on' => now()->toDateString()])->assertOk();
        $this->assertSame([170000, 30000], [$a->balance(), $m->balance()]);
        // paying
        $e = Expense::create(['department_id' => Department::first()->id, 'fund_id' => $fund->id, 'project_id' => Project::first()->id, 'description' => 'Viti', 'amount' => 40000, 'requested_on' => now()->toDateString(), 'status' => 'approved']);
        $this->postJson("/api/expenses/{$e->id}/pay")->assertJsonValidationErrors('account_id');
        $this->postJson("/api/expenses/{$e->id}/pay", ['account_id' => $m->id])->assertJsonValidationErrors('account_id');   // not enough there
        $this->postJson("/api/expenses/{$e->id}/pay", ['account_id' => $a->id])->assertOk();
        $x = $this->getJson("/api/accounts/{$a->id}/ledger?from=2020-01-01&to=".now()->toDateString())->assertOk()->json();
        $this->assertSame([100000, 130000, 3], [$x['opening'], $x['closing'], count($x['rows'])]);
        $this->getJson('/api/accounts')->assertJsonPath('total', 160000)->assertJsonPath('funds', 60000)->assertJsonCount(0, 'loose');
        $csv = $this->get("/export/accounts/{$a->id}.csv?from=2020-01-01&to=".now()->toDateString().'&lang=en')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Closing balance",,,,130000', $csv);
        $q = 'type=month&year='.now()->year.'&number='.now()->month;
        $this->getJson("/api/statement?$q")->assertJsonPath('accounts.0.closing', 130000)->assertJsonPath('accounts.0.moved', 20000);
        $this->get("/export/statement.docx?$q")->assertOk();
        // rules that protect the records
        $this->actingAs($admin)->deleteJson("/api/accounts/{$a->id}")->assertStatus(409);
        $this->putJson("/api/accounts/{$a->id}", ['is_open' => false] + $bank)->assertJsonValidationErrors('is_open');
        $this->putJson("/api/accounts/{$a->id}", ['method' => 'M-Pesa'] + $bank)->assertJsonValidationErrors('method');
        $this->putJson("/api/accounts/{$a->id}", ['number' => '999'] + $bank)->assertOk();
        $this->assertStringContainsString('details of a KDTC account were changed', \App\Models\Notice::where('user_id', $treasurer->id)->latest('id')->value('text_en'));
        $move = \App\Models\AccountMove::first();
        $this->actingAs($treasurer)->deleteJson("/api/account-moves/{$move->id}")->assertOk();
        $this->assertSame([110000, 50000], [$a->balance(), $m->balance()]);
        // money from before the opening day is already inside the opening balance
        Contribution::create(['user_id' => $u->id, 'fund_id' => $fund->id, 'account_id' => $a->id, 'amount' => 7, 'method' => 'Bank', 'paid_on' => now()->subDays(9)->toDateString(), 'status' => 'confirmed']);
        $this->assertSame(110000, $a->balance());
    }

    public function test_the_only_treasurer_can_give_too(): void
    {
        [$admin, $treasurer] = [$this->person('admin'), $this->person('treasurer')];
        $row = Contribution::create(['user_id' => $treasurer->id, 'fund_id' => Fund::first()->id, 'amount' => 1000, 'method' => 'Cash', 'paid_on' => now()->toDateString(), 'status' => 'pending']);
        $other = Contribution::create(['user_id' => $this->person()->id, 'fund_id' => Fund::first()->id, 'amount' => 1000, 'method' => 'Cash', 'paid_on' => now()->toDateString(), 'status' => 'pending']);
        $this->actingAs($treasurer)->postJson("/api/contributions/{$row->id}/confirm")->assertForbidden();
        $this->actingAs($admin)->postJson("/api/contributions/{$other->id}/confirm")->assertForbidden();   // the treasurer's work
        $this->postJson("/api/contributions/{$row->id}/confirm")->assertOk();
        $this->actingAs($treasurer)->postJson("/api/contributions/{$other->id}/reject")->assertJsonValidationErrors('reason');
        $this->postJson("/api/contributions/{$other->id}/reject", ['reason' => 'Hakuna muamala'])->assertOk();
        $this->assertSame('Hakuna muamala', $other->fresh()->declined_reason);
    }

    public function test_a_declined_person_reads_why_and_asks_again(): void
    {
        [$admin, $u] = [$this->person('admin'), $this->person('member', ['status' => 'pending'])];
        $this->actingAs($admin)->postJson("/api/members/{$u->id}/decline")->assertJsonValidationErrors('reason');
        $this->postJson("/api/members/{$u->id}/decline", ['reason' => 'Jaza kanisa'])->assertOk();
        $this->actingAs($u->fresh())->getJson('/api/state')->assertJsonPath('state.me.declined_reason', 'Jaza kanisa')->assertJsonMissingPath('state.funds');
        $this->getJson('/api/library')->assertForbidden();
        $this->postJson('/api/membership/again')->assertOk()->assertJsonPath('state.me.status', 'pending');
        $this->postJson('/api/membership/again')->assertStatus(409);
        $this->actingAs($admin)->postJson("/api/members/{$u->id}/approve")->assertOk();
    }

    public function test_work_given_to_nobody_can_be_given_later(): void
    {
        [$admin, $a, $b] = [$this->person('admin'), $this->person(), $this->person()];
        $f = \App\Models\FollowUp::create(['user_id' => $a->id, 'reason' => 'salvation', 'created_by' => $a->id]);
        $this->actingAs($b)->putJson("/api/care/{$f->id}", ['assigned_to' => $b->id])->assertForbidden();
        $this->actingAs($admin)->getJson('/api/state')->assertJsonPath('state.counts.care', 1);
        $this->putJson("/api/care/{$f->id}", ['assigned_to' => $b->id])->assertOk()->assertJsonPath('state.counts.care', 0);
        $this->actingAs($b)->getJson('/api/state')->assertJsonPath('state.counts.care', 1);
        $task = \App\Models\Task::create(['title' => 'Safisha', 'department_id' => Department::first()->id, 'created_by' => $admin->id]);
        $this->putJson("/api/tasks/{$task->id}", ['title' => 'Safisha', 'department_id' => $task->department_id, 'assigned_to' => $b->id])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/tasks/{$task->id}", ['title' => 'Safisha', 'department_id' => $task->department_id, 'assigned_to' => $b->id])->assertOk();
        $this->assertDatabaseHas('notices', ['user_id' => $b->id, 'text_en' => 'New task: Safisha']);
        // a money request is taken back only while it waits, and only by whoever asked
        $e = Expense::create(['user_id' => $a->id, 'department_id' => Department::first()->id, 'fund_id' => Fund::first()->id, 'project_id' => Project::first()->id, 'description' => 'x', 'amount' => 400, 'requested_on' => now()->toDateString(), 'status' => 'requested']);
        $this->postJson("/api/expenses/{$e->id}/withdraw")->assertForbidden();
        $a->update(['role' => 'leader']);
        $this->actingAs($a->fresh())->postJson("/api/expenses/{$e->id}/withdraw")->assertOk();
        $this->assertDatabaseMissing('expenses', ['id' => $e->id]);
    }

    public function test_the_treasurer_can_contact_someone_whose_pledge_is_late(): void
    {
        [$treasurer, $late, $soon] = [$this->person('treasurer'), $this->person('member', ['email' => 'late@k.test']), $this->person()];
        $make = fn ($u, $due) => \App\Models\Pledge::create(['user_id' => $u->id, 'fund_id' => Fund::first()->id, 'amount' => 150000, 'pledged_on' => now()->subMonth()->toDateString(), 'due_on' => $due]);
        $pledge = $make($late, now()->subDay()->toDateString());
        $make($soon, now()->toDateString());
        $rows = $this->actingAs($treasurer)->getJson('/api/pledges?all=1')->assertOk()->json();
        $this->assertSame(['phone' => $late->phone, 'email' => 'late@k.test'], $rows[0]['contact']);
        $this->assertArrayNotHasKey('contact', $rows[1]);   // its day is not over
        $this->assertArrayNotHasKey('contact', $this->actingAs($late)->getJson('/api/pledges?all=1')->json()[0]);
        // A payment for all of it waits for the treasurer: nobody needs a call.
        Contribution::create(['user_id' => $late->id, 'fund_id' => $pledge->fund_id, 'pledge_id' => $pledge->id, 'amount' => 150000, 'method' => 'M-Pesa', 'reference' => 'L1', 'paid_on' => now()->toDateString(), 'status' => 'pending']);
        $this->assertArrayNotHasKey('contact', $this->actingAs($treasurer)->getJson('/api/pledges?all=1')->json()[0]);
    }

    public function test_administrators_and_the_one_given_a_follow_up_see_the_contact(): void
    {
        [$admin, $paschal, $beth, $stephano] = [$this->person('admin'), $this->person('leader', ['name' => 'Paschal']), $this->person('member', ['name' => 'Beth']), $this->person('member', ['name' => 'Stephano', 'email' => 'steph@k.test'])];
        \App\Models\MemberDetail::updateOrCreate(['user_id' => $stephano->id], ['saved' => 'no', 'saved_ready' => 'talk']);
        $follow = \App\Models\FollowUp::create(['user_id' => $stephano->id, 'reason' => 'salvation', 'created_by' => $stephano->id]);
        $row = fn ($who) => $this->actingAs($who)->getJson('/api/care')->assertOk()->json('follow_ups.0');
        $told = fn ($who) => Notice::where('user_id', $who->id)->pluck('text_en')->implode(' | ');

        $this->assertSame([$stephano->phone, 'steph@k.test'], [$row($admin)['phone'], $row($admin)['email']]);
        $this->actingAs($admin)->putJson("/api/care/{$follow->id}", ['assigned_to' => $stephano->id])->assertJsonValidationErrors('assigned_to');   // never themselves
        $this->postJson('/api/care', ['user_id' => $beth->id, 'reason' => 'visit', 'assigned_to' => $beth->id])->assertJsonValidationErrors('assigned_to');
        $this->putJson("/api/care/{$follow->id}", ['assigned_to' => $paschal->id])->assertOk();
        $this->assertSame("Please follow up Stephano: wants to talk to someone about salvation. Phone: {$stephano->phone}. Email: steph@k.test", $told($paschal));
        $this->assertSame($stephano->phone, $row($paschal)['phone']);
        $this->assertSame($stephano->phone, $row($admin)['phone']);

        // Given to someone else: the contact goes with it.
        $this->actingAs($admin)->putJson("/api/care/{$follow->id}", ['assigned_to' => $beth->id])->assertOk();
        $this->assertStringNotContainsString($stephano->phone, $told($paschal));
        $this->assertStringContainsString($stephano->phone, $told($beth));
        $this->assertNull($row($paschal));
        $this->assertNull($row($stephano));
    }

    public function test_a_guardian_and_a_teacher_are_known_so_that_their_buttons_show(): void
    {
        $leader = $this->person('leader'); $other = $this->person('leader');
        $can = fn (User $u) => $this->actingAs($u)->getJson('/api/state')->json('state.me.can');
        $this->assertFalse($can($leader)['guides']); $this->assertFalse($can($leader)['teaches']);
        \App\Models\HomeGroup::create(['name' => 'Mbeya', 'area' => 'Mbeya', 'weekday' => 3, 'start_time' => '17:00', 'leader_id' => $leader->id, 'is_open' => true]);
        \App\Models\StudyClass::create(['name' => 'Wito', 'kind' => 'training', 'starts_on' => now()->toDateString(), 'is_open' => true, 'teacher_id' => $leader->id]);
        $this->assertTrue($can($leader)['guides']); $this->assertTrue($can($leader)['teaches']);
        $this->assertFalse($can($other)['guides']); $this->assertFalse($can($other)['teaches']);
        $this->assertArrayNotHasKey('away_count', $this->actingAs($this->person())->getJson('/api/state')->json('state.activities.0') ?? []);
    }
}
