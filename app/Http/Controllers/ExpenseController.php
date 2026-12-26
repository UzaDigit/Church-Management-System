<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** A department requests, an administrator approves, the treasurer pays. Nobody approves their own request. */
class ExpenseController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate(['description' => 'required|string|max:190', 'amount' => 'required|integer|min:100|max:10000000000', 'fund_id' => 'required|exists:funds,id', 'department_id' => 'required|integer|exists:departments,id']);
        abort_unless($request->user()->actsForDepartment((int) $data['department_id']), 403);
        Expense::create($data + ['user_id' => $request->user()->id, 'requested_on' => now()->toDateString(), 'status' => 'requested']);

        return $this->done(__('Sent for approval'));
    }

    public function approve(Request $request, Expense $expense)
    {
        abort_unless($request->user()->mayApprove($expense), 403, __('You cannot approve this request.'));
        $expense->update(['status' => 'approved', 'approved_by' => $request->user()->id]);
        AuditEntry::record('Approved expense', $this->label($expense));

        return $this->done(__('Approved. The treasurer can now pay.'));
    }

    public function reject(Request $request, Expense $expense)
    {
        abort_unless($request->user()->mayApprove($expense), 403, __('You cannot approve this request.'));
        $data = $request->validate(['reason' => 'required|string|max:190']);
        $expense->update($data + ['status' => 'rejected', 'approved_by' => $request->user()->id]);
        AuditEntry::record('Declined expense', $this->label($expense));

        return $this->done(__('Declined'));
    }

    public function pay(Request $request, Expense $expense)
    {
        DB::transaction(function () use ($request, $expense) {
            $fund = $expense->fund()->lockForUpdate()->first();
            $row = Expense::lockForUpdate()->findOrFail($expense->id);
            abort_unless($row->status === 'approved', 409, __('Already handled.'));
            abort_if($fund->balance() < $row->amount, 409, __('This fund does not have enough money.'));
            $row->update(['status' => 'paid', 'paid_on' => now()->toDateString(), 'paid_by' => $request->user()->id]);
        });
        AuditEntry::record('Paid expense', $this->label($expense));

        return $this->done(__('Marked as paid'));
    }

    private function label(Expense $e): string
    {
        return $e->description.', TZS '.number_format($e->amount);
    }
}
