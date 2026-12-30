<?php

namespace App\Http\Controllers;

use App\Support\Choices;
use App\Models\Account;
use App\Models\AccountMove;
use App\Models\AuditEntry;
use App\Models\Contribution;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\Notice;
use App\Models\User;
use App\Services\Accounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Bank accounts, mobile money and cash. Administrators add and change them; whoever handles the money moves it between them. */
class AccountController extends Controller
{
    public function __construct(private Accounts $accounts) {}

    public function index(Request $request)
    {
        $balances = $this->accounts->balances();

        return [
            'accounts' => Account::orderByDesc('is_open')->orderBy('id')->get()->map(fn (Account $a) => $a->only(['id', 'name', 'method', 'holder', 'number', 'note', 'opening_balance', 'opening_on', 'for_giving', 'is_open']) + ['balance' => $balances[$a->id]]),
            'total' => array_sum($balances), 'funds' => (int) Fund::all()->sum(fn ($f) => $f->balance()), 'loose' => $this->accounts->loose(),
            'moves' => $this->within(AccountMove::with(['from:id,name', 'to:id,name', 'user:id,name']), $request, 'moved_on')->latest('moved_on')->latest('id')->limit($request->from ? 500 : 40)->get()->map(fn ($m) => $m->only(['id', 'amount', 'moved_on', 'reference', 'note', 'cancelled']) + ['from' => $m->from->name, 'to' => $m->to->name, 'by' => $m->user?->name]),
        ];
    }

    public function save(Request $request, ?Account $account = null)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'method' => ['required', Rule::in(Choices::open('methods', $account?->method))], 'holder' => 'nullable|required_unless:method,Cash|string|max:120', 'number' => 'nullable|required_unless:method,Cash|string|max:60', 'note' => 'nullable|string|max:300',
            'opening_balance' => 'required|integer|min:0|max:100000000000', 'opening_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'for_giving' => 'boolean', 'is_open' => 'boolean',
        ]);
        $new = ! $account?->exists;
        $account = $new ? new Account : $account;
        if (! $new && $account->method !== $data['method'] && $account->used()) {
            $this->refuse('method', __('Money was already recorded in this account, so its kind cannot change. Add a new account.'));
        }
        if (! $new && $account->is_open && ! ($data['is_open'] ?? true) && $account->balance() !== 0) {
            $this->refuse('is_open', __('This account still has money. Move it to another account first.'));
        }
        $account->fill(['for_giving' => $data['method'] !== 'Cash' && ($data['for_giving'] ?? true)] + $data);
        $told = ! $new && $account->isDirty(['number', 'holder', 'method']);
        $account->save();
        AuditEntry::record($new ? 'Added an account' : 'Changed an account', $account->name);
        if ($new || $told) {
            // Members pay into this number, so a change is told to everyone who watches the money.
            Notice::send(User::office('finance_see'), ($new ? 'New KDTC account: ' : 'The details of a KDTC account were changed: ').$account->name, ($new ? 'Akaunti mpya ya KDTC: ' : 'Taarifa za akaunti ya KDTC zimebadilishwa: ').$account->name, 'accounts', 'account');
        }

        return $this->done(__('Saved'));
    }

    public function destroy(Account $account)
    {
        abort_if($account->used(), 409, __('Money was already recorded in this account. Close it instead.'));
        AuditEntry::record('Deleted an account', $account->name);
        $account->delete();

        return $this->done(__('Removed'));
    }

    public function move(Request $request)
    {
        $open = Rule::exists('accounts', 'id')->where('is_open', true);
        $data = $request->validate(['from_id' => ['required', 'integer', $open], 'to_id' => ['required', 'integer', 'different:from_id', $open], 'amount' => 'required|integer|min:1|max:100000000000', 'moved_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'reference' => 'nullable|string|max:60', 'note' => 'nullable|string|max:200']);
        $move = DB::transaction(function () use ($data, $request) {
            [$from, $to] = [Account::lockForUpdate()->find($data['from_id']), Account::find($data['to_id'])];
            if ($data['moved_on'] < max($from->opening_on, $to->opening_on)) {
                $this->refuse('moved_on', __('This day is before the account was opened here.'));
            }
            if ($from->balance() < $data['amount']) {
                $this->refuse('amount', __('This account does not have enough money.'));
            }

            return AccountMove::create($data + ['user_id' => $request->user()->id]);
        });
        AuditEntry::record('Moved money between accounts', $this->label($move));

        return $this->done(__('Saved'));
    }

    public function cancelMove(AccountMove $move)
    {
        abort_if($move->cancelled, 409, __('Already handled.'));
        abort_if($move->to->balance() < $move->amount, 409, __('This money was already spent, so it cannot be voided.'));
        $move->update(['cancelled' => true]);
        AuditEntry::record('Cancelled a transfer between accounts', $this->label($move));

        return $this->done(__('Removed'));
    }

    /** Puts money recorded earlier into its account. */
    public function assign(Request $request)
    {
        $data = $request->validate(['type' => 'required|in:contribution,expense', 'id' => 'required|integer', 'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')]]);
        $row = $data['type'] === 'contribution' ? Contribution::where('status', 'confirmed')->findOrFail($data['id']) : Expense::where('status', 'paid')->findOrFail($data['id']);
        $account = Account::find($data['account_id']);
        $row->update(['account_id' => $account->id] + ($data['type'] === 'contribution' ? ['method' => $account->method] : []));
        AuditEntry::record('Put money in its account', $account->name.', TZS '.number_format($row->amount));

        return $this->done(__('Saved'));
    }

    public function ledger(Request $request, Account $account) { return $this->accounts->ledger($account, ...$this->days($request)); }

    public function csv(Request $request, Account $account)
    {
        $x = $this->accounts->ledger($account, ...$this->days($request));
        AuditEntry::record('Downloaded an account statement', $account->name);
        $kinds = ['in' => __('Contribution'), 'out' => __('Expense'), 'move' => __('Transfer'), 'debt' => __('Loan or debt')];
        $l = app()->getLocale();

        return ExportController::csv('kdtc-'.\Illuminate\Support\Str::slug($account->name), [__('Day'), __('Kind'), __('Details'), __('Reference'), __('In'), __('Out'), __('Balance')], [
            [$x['from'], '', __('Opening balance'), '', '', '', $x['opening']],
            ...array_map(fn ($r) => [$r['day'], $kinds[$r['kind']], implode(', ', array_filter([$r['who'], $r["what_$l"]])), $r['reference'], $r['amount'] > 0 ? $r['amount'] : '', $r['amount'] < 0 ? -$r['amount'] : '', $r['balance']], $x['rows']),
            [$x['to'], '', __('Closing balance'), '', '', '', $x['closing']],
        ]);
    }

    private function days(Request $request): array
    {
        [$from, $to] = $this->dates($request);

        return [$from ?? '1970-01-01', $to ?? now()->toDateString()];   // no dates: everything until today
    }

    private function label(AccountMove $m): string { return 'TZS '.number_format($m->amount).', '.$m->from->name.' > '.$m->to->name; }
}
