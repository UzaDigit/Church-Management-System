<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The date filter of the pages (DateRange.vue): the server gives only what falls on the chosen dates. */
class DatesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CoreSeeder::class);
        $this->travelTo('2026-12-30 11:00');
        $this->admin = User::create(['name' => 'Admin', 'phone' => '+255711000001', 'password' => 'secret-123', 'role' => 'admin', 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-12-05'])->fresh();
        $fund = Fund::value('id');
        foreach ([['2026-11-30', 1000, 'confirmed'], ['2026-12-01', 2000, 'confirmed'], ['2026-12-31', 4000, 'confirmed'], ['2026-12-10', 9000, 'rejected'], ['2027-01-01', 8000, 'confirmed']] as [$day, $amount, $status]) {
            Contribution::create(['payer_name' => 'Guest', 'fund_id' => $fund, 'amount' => $amount, 'method' => 'Cash', 'paid_on' => $day, 'status' => $status]);
        }
        $e = ['project_id' => Project::value('id'), 'department_id' => Department::value('id'), 'fund_id' => $fund, 'user_id' => $this->admin->id, 'description' => 'X'];
        Expense::create($e + ['amount' => 500, 'requested_on' => '2026-11-20', 'paid_on' => '2026-12-02', 'status' => 'paid']);
        Expense::create($e + ['amount' => 700, 'requested_on' => '2026-11-20', 'status' => 'rejected']);
        $this->actingAs($this->admin);
    }

    public function test_money_is_counted_on_the_chosen_dates_only(): void
    {
        $month = 'from=2026-12-01&to=2026-12-31';
        $this->getJson("/api/contributions?$month")->assertOk()->assertJson(['total' => 3, 'sum' => 6000]);
        $this->getJson('/api/contributions?from=&to=')->assertOk()->assertJson(['total' => 5, 'sum' => 15000]);
        $this->assertSame([500], array_column($this->getJson("/api/expenses?$month")->assertOk()->json(), 'amount'));
        $this->assertSame([700], array_column($this->getJson('/api/expenses?from=2026-11-01&to=2026-11-30')->json(), 'amount'));
        $this->getJson("/api/overview?$month")->assertOk()->assertJson(['income' => 6000, 'spent' => 500, 'joined' => 1]);
        $csv = $this->get("/export/contributions.csv?$month")->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-12-31', $csv);
        $this->assertStringNotContainsString('2027-01-01', $csv);
        $this->assertStringContainsString('500', $this->get("/export/expenses.csv?$month")->assertOk()->streamedContent());
        $this->assertStringContainsString('Admin', $this->get('/export/members.csv?from=2026-12-30&to=2026-12-30')->assertOk()->streamedContent());
        $this->assertStringNotContainsString('+255711000001', $this->get('/export/members.csv?from=2026-12-29&to=2026-12-29')->assertOk()->streamedContent());
    }

    public function test_the_financial_report_takes_any_dates(): void
    {
        $same = $this->getJson('/api/statement?from=2026-12-01&to=2026-12-31')->assertOk()->json();
        $this->assertSame($this->getJson('/api/statement?type=month&year=2026&number=12')->json(), $same);
        $this->getJson('/api/statement?from=2026-07-01&to=2026-12-31')->assertJson(['type' => 'half', 'number' => 2]);
        $week = $this->getJson('/api/statement?from=2026-11-30&to=2026-12-06')->assertOk()->assertJson(['type' => 'dates', 'income' => 3000, 'spent' => 500, 'before' => ['2026-11-23', '2026-11-29'], 'opening' => 0, 'closing' => 2500])->json();
        $this->assertSame([['month' => '2026-11', 'in' => 1000, 'out' => 0], ['month' => '2026-12', 'in' => 2000, 'out' => 500]], $week['months']);
        // Without dates: everything until today, and what is dated later waits for its day.
        $this->getJson('/api/statement')->assertOk()->assertJson(['type' => 'dates', 'from' => '2026-11-30', 'to' => '2026-12-30', 'opening' => 0, 'income' => 3000, 'spent' => 500, 'closing' => 2500]);
        $this->getJson('/api/overview')->assertOk()->assertJson(['income' => 3000, 'spent' => 500, 'joined' => 1]);
        $this->get('/export/statement.docx')->assertOk();
        $a = \App\Models\Account::create(['name' => 'Cash', 'method' => 'Cash', 'opening_balance' => 50, 'opening_on' => '2026-12-01', 'is_open' => true]);
        $this->getJson("/api/accounts/$a->id/ledger")->assertOk()->assertJson(['opening' => 50, 'closing' => 50]);
        $this->getJson('/api/absences/all?past=1')->assertOk();
        $this->get('/export/statement.docx?from=2026-11-30&to=2026-12-06')->assertOk();
        $this->get('/export/statement.csv?from=2026-11-30&to=2026-12-06')->assertOk();
    }

    public function test_every_list_accepts_dates_and_refuses_wrong_ones(): void
    {
        foreach (['accounts', 'audit', 'emails/log', 'records-history', 'absences/all', 'contributions', 'expenses', ...array_map(fn ($k) => "records/$k", array_keys(config('records')))] as $url) {
            $this->getJson("/api/$url?from=2026-12-01&to=2026-12-31")->assertOk();
            $this->getJson("/api/$url?from=2026-12-31&to=2026-12-01")->assertStatus(422);
        }
        $this->assertSame(1, $this->getJson('/api/records/users?from=2026-12-30&to=2026-12-30')->json('total'));
        $this->assertSame(0, $this->getJson('/api/records/users?from=2026-12-29&to=2026-12-29')->json('total'));
        $member = User::create(['name' => 'M', 'phone' => '+255711000002', 'password' => 'secret-123', 'role' => 'member', 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
        $this->actingAs($member)->getJson('/api/overview?from=2026-12-01&to=2026-12-31')->assertForbidden();
        $this->actingAs($member)->getJson('/api/contributions?from=2026-12-01&to=2026-12-31')->assertForbidden();
        $this->actingAs($member)->getJson('/api/expenses?from=2026-01-01&to=2026-12-31')->assertStatus(403);
    }
}
