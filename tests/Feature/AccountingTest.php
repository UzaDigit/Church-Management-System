<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Contribution;
use App\Models\Debt;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\Project;
use App\Models\User;
use App\Services\Accounts;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Income statement, cash flow and balance sheet from the same records, always agreeing with each other. */
class AccountingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $fund;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CoreSeeder::class);
        $this->travelTo('2026-12-30 11:00');
        $this->withHeader('X-Locale', 'en');
        $this->admin = User::create(['name' => 'Admin', 'phone' => '+255711000001', 'password' => 'secret-123', 'role' => 'admin', 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
        $this->fund = Fund::value('id');
        $this->actingAs($this->admin);
    }

    private function gift(int $amount, string $day, ?int $account = null): void { Contribution::create(['payer_name' => 'Guest', 'fund_id' => $this->fund, 'amount' => $amount, 'method' => 'Cash', 'paid_on' => $day, 'status' => 'confirmed', 'account_id' => $account]); }

    private function bill(int $amount, string $day, ?string $kind, ?int $account = null): Expense
    {
        return Expense::create(['project_id' => Project::value('id'), 'department_id' => Department::value('id'), 'fund_id' => $this->fund, 'user_id' => $this->admin->id, 'description' => "Bill $kind", 'amount' => $amount, 'requested_on' => $day, 'paid_on' => $day, 'status' => 'paid', 'account_id' => $account, 'category' => $kind]);
    }

    private function line(array $rows, string $name, string $of = 'now') { return collect($rows)->firstWhere('en', $name)[$of] ?? null; }

    public function test_the_three_statements_agree(): void
    {
        $bank = Account::create(['name' => 'CRDB', 'method' => 'Bank', 'opening_balance' => 100000, 'opening_on' => '2026-11-01', 'is_open' => true]);
        $this->gift(50000, '2026-10-15');                  // before the account: inside its opening balance
        $this->gift(200000, '2026-11-10', $bank->id);
        $this->gift(300000, '2026-12-05', $bank->id);
        $this->gift(7000, '2026-12-06');                   // not yet put in an account
        $this->bill(40000, '2026-12-07', 'rent', $bank->id);
        $this->bill(10000, '2026-12-08', null, $bank->id);
        $chairs = $this->bill(120000, '2026-12-10', null, $bank->id);
        // property: old, given, and bought with an expense, which stops being a cost
        $this->postJson('/api/assets', ['name' => 'Land', 'quantity' => 1, 'condition' => 'good', 'value' => 1000000, 'got' => 'owned'])->assertOk();
        $this->postJson('/api/assets', ['name' => 'Piano', 'quantity' => 1, 'condition' => 'good', 'value' => 90000, 'got' => 'given'])->assertJsonValidationErrors('got_on');
        $this->postJson('/api/assets', ['name' => 'Piano', 'quantity' => 1, 'condition' => 'good', 'value' => 90000, 'got' => 'given', 'got_on' => '2026-12-15'])->assertOk();
        $this->postJson('/api/assets', ['name' => 'Chairs', 'quantity' => 20, 'condition' => 'good', 'value' => 130000, 'got' => 'bought', 'expense_id' => $chairs->id])->assertJsonValidationErrors('value');
        $this->postJson('/api/assets', ['name' => 'Chairs', 'quantity' => 20, 'condition' => 'good', 'got' => 'bought', 'life' => 1, 'expense_id' => $chairs->id])->assertOk();
        $this->assertSame(['property', 120000], [$chairs->fresh()->category, Asset::where('name', 'Chairs')->value('value')]);
        // a loan, partly paid back; money lent; and a debt from before
        $debt = fn (array $x) => $this->postJson('/api/debts', $x);
        $debt(['kind' => 'owe', 'name' => 'Loan', 'amount' => 500000, 'began_on' => '2026-12-12'])->assertJsonValidationErrors('account_id');
        $debt(['kind' => 'owe', 'name' => 'Loan', 'amount' => 500000, 'began_on' => '2026-10-12', 'account_id' => $bank->id])->assertJsonValidationErrors('began_on');
        $debt(['kind' => 'owe', 'name' => 'Loan', 'amount' => 500000, 'began_on' => '2026-12-12', 'account_id' => $bank->id])->assertOk();
        $debt(['kind' => 'due', 'name' => 'Advance', 'amount' => 30000, 'began_on' => '2026-12-13', 'account_id' => $bank->id])->assertOk();
        $debt(['kind' => 'due', 'name' => 'Too much', 'amount' => 99000000, 'began_on' => '2026-12-13', 'account_id' => $bank->id])->assertJsonValidationErrors('account_id');
        $debt(['kind' => 'owe', 'name' => 'Old debt', 'amount' => 60000, 'began_on' => '2026-12-01', 'old' => true])->assertOk();
        $loan = Debt::where('name', 'Loan')->first();
        $this->postJson("/api/debts/$loan->id/payments", ['amount' => 600000, 'paid_on' => '2026-12-20', 'account_id' => $bank->id])->assertJsonValidationErrors('amount');
        $this->postJson("/api/debts/$loan->id/payments", ['amount' => 200000, 'paid_on' => '2026-12-20', 'account_id' => $bank->id])->assertOk();

        $x = $this->getJson('/api/accounting?from=2026-12-01&to=2026-12-31')->assertOk()->json();
        $worn = (int) round(120000 * 20 / 365.25);         // the chairs, from 10 to 30 December
        $this->assertTrue($x['agrees']);
        $this->assertSame('month', $x['type']);
        $this->assertSame([$this->line($x['income'], 'Total income'), $this->line($x['income'], 'Property given to KDTC')], [307000 + 90000, 90000]);
        $this->assertSame([40000, 10000, $worn], [$this->line($x['income'], 'Rent'), $this->line($x['income'], 'Kind not chosen yet'), $this->line($x['income'], 'Depreciation of property')]);
        $surplus = 397000 - 50000 - $worn;
        $this->assertSame($surplus, $this->line($x['income'], 'Surplus'));
        $this->assertSame(200000, $this->line($x['income'], 'Surplus', 'before'));

        $this->assertSame([257000, -150000, 300000, 407000], array_map(fn ($n) => $this->line($x['cash'], $n), ['Net cash from operating activities', 'Net cash from investing activities', 'Net cash from financing activities', 'Change in cash']));
        $this->assertSame([300000, 707000], [$this->line($x['cash'], 'Cash at the start'), $this->line($x['cash'], 'Cash at the end')]);
        $this->assertSame(0, $this->line($x['cash'], 'Opening balances of accounts'));
        $this->assertSame(700000, app(Accounts::class)->balances()[$bank->id]);   // and 7,000 without an account
        $this->assertSame(700000, $this->getJson("/api/accounts/$bank->id/ledger")->json('closing'));

        $b = $x['balance'];
        $this->assertSame([700000, 7000, 30000, 1210000, -$worn], array_map(fn ($n) => $this->line($b, $n), ['CRDB', 'Money without an account', 'Money owed to KDTC', 'Property, at cost', 'Less: depreciation of property']));
        $assets = 1947000 - $worn;
        $this->assertSame([$assets, 360000, $assets - 360000, $assets], array_map(fn ($n) => $this->line($b, $n), ['Total assets', 'Loans and debts to pay', 'Total net assets', 'Liabilities and net assets']));
        // start: bank 300,000 and the land; the old debt was there before recording
        $this->assertSame([1300000, -60000, $surplus], array_map(fn ($n) => $this->line($b, $n), ['At the start of the period', 'Already there when recording began', 'Surplus of the period']));

        // over all dates everything that was there before is brought in: the opening balance less what was recorded before it, land and old debt
        $all = $this->getJson('/api/accounting')->assertOk()->json();
        $this->assertTrue($all['agrees']);
        $this->assertNull($all['before']);
        $this->assertSame('2026-10-15', $all['from']);
        $this->assertSame([50000, 707000], [$this->line($all['cash'], 'Opening balances of accounts'), $this->line($all['cash'], 'Cash at the end')]);
        $this->assertSame(50000 + 1000000 - 60000, $this->line($all['balance'], 'Already there when recording began'));

        $this->getJson('/api/statement?from=2026-12-01&to=2026-12-31')->assertJson(['income' => 307000, 'spent' => 170000]);
        foreach (['docx', 'xlsx'] as $f) {
            $this->get("/export/accounting.$f?from=2026-12-01&to=2026-12-31&lang=sw")->assertOk();
            $this->get("/export/accounting.$f")->assertOk();
            $this->assertStringContainsString('KDTC-mizania-2026-12-01', $this->get("/export/accounting.$f?from=2026-12-01&to=2026-12-31&parts=balance")->assertOk()->headers->get('content-disposition'));
            $this->assertStringContainsString('KDTC-mapato-na-matumizi-mizania', $this->get("/export/accounting.$f?parts=balance,income,other")->assertOk()->headers->get('content-disposition'));
        }
    }

    public function test_it_works_with_nothing_recorded_and_only_for_those_who_see_the_money(): void
    {
        $this->assertTrue($this->getJson('/api/accounting')->assertOk()->json('agrees'));
        $this->assertTrue($this->getJson('/api/accounting?from=2026-01-01&to=2026-12-31')->assertOk()->json('agrees'));
        $this->gift(5000, '2026-12-01');
        $e = $this->bill(2000, '2026-12-02', null);
        $this->assertSame(3000, $this->line($this->getJson('/api/accounting')->json('balance'), 'Cash and bank'));
        $this->putJson("/api/expenses/$e->id/kind", ['category' => 'nonsense'])->assertJsonValidationErrors('category');
        $this->putJson("/api/expenses/$e->id/kind", ['category' => 'transport'])->assertOk();
        $this->assertSame([], $this->getJson('/api/accounting')->json('unsorted'));
        $m = User::create(['name' => 'M', 'phone' => '+255711000002', 'password' => 'secret-123', 'role' => 'member', 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
        $this->actingAs($m)->getJson('/api/accounting')->assertForbidden();
        $this->postJson('/api/debts', [])->assertForbidden();
        $this->get('/export/accounting.docx')->assertForbidden();
        // someone who only may see the finances does not see the accounting; the treasurer does
        $sees = \App\Models\Leadership::create(['name_sw' => 'Mkaguzi', 'name_en' => 'Auditor', 'permissions' => ['finance_see']]);
        $m->update(['role' => 'leader', 'leadership_id' => $sees->id]);
        $this->actingAs($m->fresh())->getJson('/api/statement')->assertOk();
        $this->getJson('/api/accounting')->assertForbidden();
        $this->get('/export/accounting.xlsx')->assertForbidden();
        $treasurer = User::create(['name' => 'T', 'phone' => '+255711000003', 'password' => 'secret-123', 'role' => 'treasurer', 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
        $this->actingAs($treasurer)->getJson('/api/accounting')->assertOk();
        $this->getJson('/api/assets/bills')->assertForbidden();
    }

    public function test_a_payment_of_a_debt_can_be_taken_back(): void
    {
        $box = Account::create(['name' => 'Box', 'method' => 'Cash', 'opening_balance' => 1000, 'opening_on' => '2026-12-01', 'is_open' => true]);
        $this->postJson('/api/debts', ['kind' => 'owe', 'name' => 'Loan', 'amount' => 5000, 'began_on' => '2026-12-05', 'account_id' => $box->id])->assertOk();
        $d = Debt::first();
        $this->postJson("/api/debts/$d->id/payments", ['amount' => 5000, 'paid_on' => '2026-12-06', 'account_id' => $box->id])->assertOk();
        $this->assertSame(1000, $box->balance());
        $this->deleteJson("/api/debts/$d->id")->assertStatus(409);
        $this->deleteJson('/api/debt-payments/'.$d->payments()->value('id'))->assertOk();
        $this->assertSame(6000, $box->balance());
        $this->deleteJson("/api/debts/$d->id")->assertOk();
        $this->assertSame(1000, $box->balance());
        $this->deleteJson("/api/accounts/$box->id")->assertOk();
    }
}
