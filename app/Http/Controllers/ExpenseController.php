<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AuditEntry;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\Notice;
use App\Models\Project;
use App\Models\User;
use App\Services\StateBuilder;
use App\Support\Choices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** A department requests money for an open project, an administrator approves, the treasurer pays. See User::mayApprove. */
class ExpenseController extends Controller
{
    /** The requests of the chosen dates, also those too old for the first screen. */
    public function index(Request $request, StateBuilder $state) { return $state->expenses($request->user(), $this->dates($request)); }

    public function store(Request $request)
    {
        $data = $request->validate(['description' => 'required|string|max:190', 'amount' => 'required|integer|min:100|max:10000000000', 'project_id' => ['required', Rule::exists('projects', 'id')->where('is_open', true)], 'department_id' => 'required|integer|exists:departments,id', 'category' => ['nullable', Rule::in(Choices::open('expense_kinds'))]]);
        abort_unless($request->user()->actsForDepartment((int) $data['department_id']), 403);
        $data['fund_id'] = Project::find($data['project_id'])->fund_id;
        $expense = Expense::create($data + ['user_id' => $request->user()->id, 'requested_on' => now()->toDateString(), 'status' => 'requested']);
        $approvers = $request->user()->isAdmin() ? User::otherApprovers($request->user()->id) : User::approvers();
        Notice::send($approvers->pluck('id'), 'Expense waiting for approval: '.$this->label($expense), 'Matumizi yanasubiri idhini: '.$this->label($expense), 'expenses', 'expense_new');

        return $this->done(__('Sent for approval'));
    }

    /** Whoever asked takes the request back while it still waits. */
    public function withdraw(Request $request, Expense $expense)
    {
        abort_unless($expense->user_id === $request->user()->id, 403);
        abort_unless(Expense::whereKey($expense->id)->where('status', 'requested')->delete(), 409, __('Already handled.'));
        AuditEntry::record('Withdrew own money request', $this->label($expense));

        return $this->done(__('Removed'));
    }

    public function approve(Request $request, Expense $expense)
    {
        abort_unless($request->user()->mayApprove($expense), 403, __('You cannot approve this request.'));
        $expense->update(['status' => 'approved', 'approved_by' => $request->user()->id]);
        Notice::send($expense->user_id, 'Expense approved: '.$this->label($expense), 'Matumizi yameidhinishwa: '.$this->label($expense), 'expenses', 'expense_answer');
        AuditEntry::record($expense->user_id === $request->user()->id ? 'Approved own expense' : 'Approved expense', $this->label($expense));
        Notice::send(User::allowed('finance_handle')->pluck('id'), 'Expense to pay: '.$this->label($expense), 'Matumizi ya kulipa: '.$this->label($expense), 'expenses', 'expense_pay');

        return $this->done(__('Approved. The treasurer can now pay.'));
    }

    public function reject(Request $request, Expense $expense)
    {
        abort_unless($request->user()->mayApprove($expense), 403, __('You cannot approve this request.'));
        $data = $request->validate(['reason' => 'required|string|max:190']);
        $expense->update($data + ['status' => 'rejected', 'approved_by' => $request->user()->id]);
        Notice::send($expense->user_id, 'Expense declined: '.$this->label($expense).'. '.$data['reason'], 'Matumizi yamekataliwa: '.$this->label($expense).'. '.$data['reason'], 'expenses', 'expense_answer');
        AuditEntry::record('Declined expense', $this->label($expense));

        return $this->done(__('Declined'));
    }

    public function pay(Request $request, Expense $expense)
    {
        // Normally the project's fund; the treasurer may pay from another one.
        $data = $request->validate(['fund_id' => 'nullable|exists:funds,id', 'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where('is_open', true)], 'category' => ['nullable', Rule::in(Choices::open('expense_kinds', $expense->category))]]);
        $fundId = $data['fund_id'] ?? $expense->fund_id;
        if (! isset($data['account_id']) && Account::open()->exists()) {
            $this->refuse('account_id', __('Choose the account the money was paid from.'));
        }
        DB::transaction(function () use ($request, $expense, $fundId, $data) {
            $account = Account::lockForUpdate()->find($data['account_id'] ?? 0);
            $fund = Fund::lockForUpdate()->findOrFail($fundId);
            $row = Expense::lockForUpdate()->findOrFail($expense->id);
            abort_unless($row->status === 'approved', 409, __('Already handled.'));
            abort_if($fund->balance() < $row->amount, 409, __('This fund does not have enough money. Choose another fund.'));
            if ($account && $account->balance() < $row->amount) {
                $this->refuse('account_id', __('This account does not have enough money.'));
            }
            $row->update(['fund_id' => $fundId, 'account_id' => $account?->id, 'status' => 'paid', 'paid_on' => now()->toDateString(), 'paid_by' => $request->user()->id, 'category' => $data['category'] ?? $row->category]);
        });
        // Money that leaves KDTC is told to administrators too.
        Notice::send([$expense->user_id, ...User::office(null)], 'Expense paid: '.$this->label($expense), 'Matumizi yamelipwa: '.$this->label($expense), 'expenses', 'expense_answer');
        AuditEntry::record('Paid expense', $this->label($expense));

        return $this->done(__('Marked as paid'));
    }

    private function label(Expense $e): string
    {
        return $e->description.', TZS '.number_format($e->amount);
    }
}
