<?php

namespace App\Http\Controllers;

use App\Documents\ReportDocument;
use App\Models\Account;
use App\Models\Asset;
use App\Models\AuditEntry;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\Expense;
use App\Services\Accounting;
use App\Services\Papers;
use App\Support\Choices;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The three accounting statements, and the two things only they need: the kinds of the expenses, and the debts. */
class AccountingController extends Controller
{
    public function __construct(private Accounting $books, private Papers $papers) {}

    public function show(Request $request)
    {
        $a = $this->books->build(...$this->span($request));

        return $a + ['signatures' => $this->papers->signed('accounting', $this->papers->ofAccounting($a)),
            'unsorted' => Expense::with('project:id,name_sw,name_en')->where('status', 'paid')->whereNull('category')->latest('paid_on')->limit(100)->get()->map(fn ($e) => $e->only(['id', 'description', 'amount', 'paid_on', 'project_id'])),
            'debts' => Debt::with(['payments.account:id,name', 'account:id,name'])->orderBy('began_on')->orderBy('id')->get()->map(fn (Debt $d) => $d->only(['id', 'kind', 'name', 'amount', 'began_on', 'due_on', 'note']) + ['account' => $d->account?->name, 'left' => $d->amount - $d->payments->sum('amount'), 'payments' => $d->payments->map(fn ($p) => $p->only(['id', 'amount', 'paid_on']) + ['account' => $p->account->name])]),
        ];
    }

    public function word(Request $request, ReportDocument $document)
    {
        return $this->file($request, 'docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $document->accounting(...));
    }

    public function excel(Request $request, ReportDocument $document)
    {
        return $this->file($request, 'xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $document->accountingBook(...));
    }

    private function file(Request $request, string $end, string $type, callable $write)
    {
        // parts=income,cash,balance: the statements that were chosen; without it, all three.
        $parts = array_values(array_intersect(Accounting::STATEMENTS, explode(',', (string) $request->query('parts', '')))) ?: Accounting::STATEMENTS;
        $data = ['parts' => $parts] + $this->books->build(...$this->span($request));
        $data['signatures'] = $this->papers->signed('accounting', $this->papers->ofAccounting($data));
        $names = ['income' => 'mapato-na-matumizi', 'cash' => 'mtiririko-wa-fedha', 'balance' => 'mizania'];
        $name = count($parts) === 3 ? 'uhasibu' : implode('-', array_map(fn ($p) => $names[$p], $parts));
        $path = tempnam(sys_get_temp_dir(), 'kdtc');
        $write($data, $path);
        AuditEntry::record('Downloaded the accounting statements', $data['from'].' - '.$data['to'].(count($parts) === 3 ? '' : ', '.str_replace('-', ' ', implode(', ', array_map(fn ($p) => $names[$p], $parts)))));

        return response()->download($path, "KDTC-$name-{$data['from']}-{$data['to']}.$end", ['Content-Type' => $type])->deleteFileAfterSend();
    }

    private function span(Request $request): array { return array_map(fn ($d) => $d ? CarbonImmutable::parse($d) : null, $this->dates($request)); }

    /** What a paid expense was for. "Property" takes it out of the costs and puts it on the balance sheet. */
    public function sort(Request $request, Expense $expense)
    {
        $kind = $request->validate(['category' => ['required', Rule::in(Choices::open('expense_kinds', $expense->category))]])['category'];
        abort_unless($expense->status === 'paid', 409, __('Already handled.'));
        abort_if($kind !== Accounting::PROPERTY && Asset::where('expense_id', $expense->id)->exists(), 409, __('Property in the list was bought with this expense.'));
        $expense->update(['category' => $kind]);
        AuditEntry::record('Chose the kind of an expense', $expense->description.': '.Choices::word('expense_kinds', $kind));

        return $this->done(__('Saved'));
    }

    public function debt(Request $request)
    {
        $data = $request->validate(['kind' => 'required|in:owe,due', 'name' => 'required|string|max:160', 'amount' => 'required|integer|min:1|max:100000000000', 'began_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'due_on' => 'nullable|date_format:Y-m-d|after_or_equal:began_on', 'old' => 'boolean',
            'account_id' => ['nullable', 'required_unless:old,true', 'integer', Rule::exists('accounts', 'id')->where('is_open', true)], 'note' => 'nullable|string|max:300'], ['account_id.required_unless' => __('Choose the account the money went into or came from.')]);
        $old = $data['old'] ?? false;
        unset($data['old']);
        $debt = DB::transaction(function () use ($data, $old, $request) {
            $old ? $data['account_id'] = null : $this->ready($data['account_id'], $data['began_on'], $data['kind'] === 'due' ? $data['amount'] : 0, 'began_on');

            return Debt::create($data + ['user_id' => $request->user()->id]);
        });
        AuditEntry::record('Recorded a debt', $this->label($debt));

        return $this->done(__('Saved'));
    }

    public function pay(Request $request, Debt $debt)
    {
        $data = $request->validate(['amount' => 'required|integer|min:1', 'paid_on' => 'required|date_format:Y-m-d|before_or_equal:today|after_or_equal:'.$debt->began_on, 'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('is_open', true)]]);
        DB::transaction(function () use ($data, $debt, $request) {
            $row = Debt::lockForUpdate()->findOrFail($debt->id);
            if ($data['amount'] > $row->left()) {
                $this->refuse('amount', __('This is more than what is left: TZS :n.', ['n' => number_format($row->left())]));
            }
            $this->ready($data['account_id'], $data['paid_on'], $row->kind === 'owe' ? $data['amount'] : 0, 'paid_on');
            $row->payments()->create($data + ['user_id' => $request->user()->id]);
        });
        AuditEntry::record('Recorded a payment of a debt', $debt->name.', TZS '.number_format($data['amount']));

        return $this->done(__('Saved'));
    }

    /** Removes the last payment, or a debt without payments. The money goes back to where it was. */
    public function unpay(DebtPayment $payment)
    {
        abort_if($payment->debt->kind === 'due' && $payment->account->balance() < $payment->amount, 409, __('This money was already spent, so it cannot be voided.'));
        AuditEntry::record('Removed a payment of a debt', $payment->debt->name.', TZS '.number_format($payment->amount));
        $payment->delete();

        return $this->done(__('Removed'));
    }

    public function drop(Debt $debt)
    {
        abort_if($debt->payments()->exists(), 409, __('Payments were recorded on this debt. Remove them first.'));
        abort_if($debt->kind === 'owe' && $debt->account && $debt->account->balance() < $debt->amount, 409, __('This money was already spent, so it cannot be voided.'));
        AuditEntry::record('Removed a debt', $this->label($debt));
        $debt->delete();

        return $this->done(__('Removed'));
    }

    /** The account was open on that day, and holds what goes out. */
    private function ready(int $id, string $day, int $out, string $field): void
    {
        $account = Account::lockForUpdate()->findOrFail($id);
        if ($day < $account->opening_on) {
            $this->refuse($field, __('This day is before the account was opened here.'));
        }
        if ($out && $account->balance() < $out) {
            $this->refuse('account_id', __('This account does not have enough money.'));
        }
    }

    private function label(Debt $d): string { return $d->name.', TZS '.number_format($d->amount); }
}
