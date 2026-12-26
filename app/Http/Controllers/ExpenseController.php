<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\Notice;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** A department requests money for an open project, an administrator approves, the treasurer pays. See User::mayApprove. */
class ExpenseController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate(['description' => 'required|string|max:190', 'amount' => 'required|integer|min:100|max:10000000000', 'project_id' => ['required', Rule::exists('projects', 'id')->where('is_open', true)], 'department_id' => 'required|integer|exists:departments,id']);
        abort_unless($request->user()->actsForDepartment((int) $data['department_id']), 403);
        $data['fund_id'] = Project::find($data['project_id'])->fund_id;
        $expense = Expense::create($data + ['user_id' => $request->user()->id, 'requested_on' => now()->toDateString(), 'status' => 'requested']);
        $approvers = $request->user()->isAdmin() ? User::otherApprovers($request->user()->id) : User::active()->where('role', 'admin');
        foreach ($approvers->pluck('id') as $id) {
            Notice::send($id, 'Expense waiting for approval: '.$expense->description, 'Matumizi yanasubiri idhini: '.$expense->description, 'expenses');
        }

        return $this->done(__('Sent for approval'));
    }

    public function approve(Request $request, Expense $expense)
    {
        abort_unless($request->user()->mayApprove($expense), 403, __('You cannot approve this request.'));
        $expense->update(['status' => 'approved', 'approved_by' => $request->user()->id]);
        Notice::send($expense->user_id, 'Expense approved: '.$expense->description, 'Matumizi yameidhinishwa: '.$expense->description, 'expenses');
        AuditEntry::record($expense->user_id === $request->user()->id ? 'Approved own expense' : 'Approved expense', $this->label($expense));
        foreach (User::active()->where('role', 'treasurer')->pluck('id') as $id) {
            Notice::send($id, 'Expense to pay: '.$expense->description, 'Matumizi ya kulipa: '.$expense->description, 'expenses');
        }

        return $this->done(__('Approved. The treasurer can now pay.'));
    }

    public function reject(Request $request, Expense $expense)
    {
        abort_unless($request->user()->mayApprove($expense), 403, __('You cannot approve this request.'));
        $data = $request->validate(['reason' => 'required|string|max:190']);
        $expense->update($data + ['status' => 'rejected', 'approved_by' => $request->user()->id]);
        Notice::send($expense->user_id, 'Expense declined: '.$expense->description, 'Matumizi yamekataliwa: '.$expense->description, 'expenses');
        AuditEntry::record('Declined expense', $this->label($expense));

        return $this->done(__('Declined'));
    }

    public function pay(Request $request, Expense $expense)
    {
        // Normally the project's fund; the treasurer may pay from another one.
        $fundId = $request->validate(['fund_id' => 'nullable|exists:funds,id'])['fund_id'] ?? $expense->fund_id;
        DB::transaction(function () use ($request, $expense, $fundId) {
            $fund = Fund::lockForUpdate()->findOrFail($fundId);
            $row = Expense::lockForUpdate()->findOrFail($expense->id);
            abort_unless($row->status === 'approved', 409, __('Already handled.'));
            abort_if($fund->balance() < $row->amount, 409, __('This fund does not have enough money. Choose another fund.'));
            $row->update(['fund_id' => $fundId, 'status' => 'paid', 'paid_on' => now()->toDateString(), 'paid_by' => $request->user()->id]);
        });
        Notice::send($expense->user_id, 'Expense paid: '.$expense->description, 'Matumizi yamelipwa: '.$expense->description, 'expenses');
        AuditEntry::record('Paid expense', $this->label($expense));

        return $this->done(__('Marked as paid'));
    }

    private function label(Expense $e): string
    {
        return $e->description.', TZS '.number_format($e->amount);
    }
}
