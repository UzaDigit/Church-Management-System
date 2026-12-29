<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Budget;
use App\Models\BudgetPlan;
use App\Models\BudgetYear;
use App\Models\Contribution;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The budget of KDTC, made from either side: departments write what they need, or the main amount is set and shared among them.
 * Administrators and whoever handles the money share it out; an administrator approves it, and from then on nothing changes until it is opened again.
 */
class BudgetController extends Controller
{
    private const YEAR = 'required|integer|min:2020|max:2100';

    public function index(Request $request)
    {
        $me = $request->user();
        $year = (int) ($request->validate(['year' => 'nullable|integer|min:2020|max:2100'])['year'] ?? now()->year);
        $all = $me->seesFinance();
        $head = BudgetYear::with('approver:id,name')->firstWhere('year', $year);
        $sum = fn (int $y, array $status) => Expense::whereIn('status', $status)->whereBetween(in_array('paid', $status) ? 'paid_on' : 'requested_on', ["$y-01-01", "$y-12-31"])->groupBy('department_id')->selectRaw('department_id, sum(amount) as total')->pluck('total', 'department_id');
        [$given, $before, $spent, $spentBefore, $coming] = [Budget::where('year', $year)->pluck('amount', 'department_id'), Budget::where('year', $year - 1)->pluck('amount', 'department_id'), $sum($year, ['paid']), $sum($year - 1, ['paid']), $sum($year, ['approved'])];
        $plans = BudgetPlan::with('writer:id,name')->whereIn('year', [$year, $year - 1])->get()->groupBy('year')->map->keyBy('department_id');
        $in = fn (int $y) => (int) Contribution::where('status', 'confirmed')->whereBetween('paid_on', ["$y-01-01", "$y-12-31"])->sum('amount');

        return [
            'year' => $year, 'approved_on' => $head?->approved_at?->toDateString(), 'approved_by' => $head?->approver?->name,
            'may_share' => $this->shares($me), 'may_approve' => $me->isAdmin(),
            // The whole of KDTC is only for those who see its money.
            'total' => $all ? $head?->total : null, 'received' => $all ? $in($year) : null, 'received_before' => $all ? $in($year - 1) : null,
            'rows' => Department::orderBy('id')->when(! $all, fn ($q) => $q->whereKey($me->department_id ?? 0))->get()->map(function (Department $d) use ($me, $year, $head, $given, $before, $spent, $spentBefore, $coming, $plans) {
                $plan = $plans[$year][$d->id] ?? null;

                return ['department_id' => $d->id, 'budget' => (int) ($given[$d->id] ?? 0), 'spent' => (int) ($spent[$d->id] ?? 0), 'coming' => (int) ($coming[$d->id] ?? 0),
                    'before' => (int) ($before[$d->id] ?? 0), 'spent_before' => (int) ($spentBefore[$d->id] ?? 0),
                    'asked' => (int) $plan?->amount, 'status' => $plan?->status, 'lines' => $plan?->lines ?? [], 'reason' => $plan?->reason, 'by' => $plan?->writer?->name,
                    'lines_before' => $plans[$year - 1][$d->id]->lines ?? [], 'can_write' => ! $head?->approved_at && $me->actsForDepartment($d->id)];
            }),
        ];
    }

    /** A department writes what it needs; kept as a draft, or sent. */
    public function plan(Request $request)
    {
        $data = $request->validate(['year' => self::YEAR, 'department_id' => 'required|integer|exists:departments,id', 'send' => 'required|boolean', 'lines' => 'required|array|min:1|max:60',
            'lines.*.name' => 'required|string|max:160', 'lines.*.quantity' => 'required|integer|min:1|max:100000', 'lines.*.price' => 'required|integer|min:1|max:10000000000'],
            ['lines.required' => __('Write at least one item.'), 'lines.*.name.required' => __('Write the name of each item.'), 'lines.*.quantity.*' => __('Write how many, from 1.'), 'lines.*.price.*' => __('Write the price of each item.')]);
        abort_unless($request->user()->actsForDepartment((int) $data['department_id']), 403);
        $this->stillOpen($data['year']);
        $lines = array_map(fn ($l) => ['name' => trim($l['name']), 'quantity' => (int) $l['quantity'], 'price' => (int) $l['price']], array_values($data['lines']));
        $amount = array_sum(array_map(fn ($l) => $l['quantity'] * $l['price'], $lines));
        $amount > 100000000000 && $this->refuse('lines', __('This total is too big. Check the numbers.'));
        BudgetPlan::updateOrCreate(['year' => $data['year'], 'department_id' => $data['department_id']], ['lines' => $lines, 'amount' => $amount, 'status' => $data['send'] ? 'sent' : 'draft', 'written_by' => $request->user()->id] + ($data['send'] ? ['reason' => null] : []));
        if ($data['send']) {
            $d = Department::find($data['department_id']);
            $money = 'TZS '.number_format($amount);
            Notice::send(array_diff(User::office('finance_handle'), [$request->user()->id]), "{$d->name_en} sent its budget for {$data['year']}: $money", "{$d->name_sw} imetuma bajeti yake ya {$data['year']}: $money", 'budget', 'budget');
            AuditEntry::record('Sent a department budget', "{$d->name_sw} {$data['year']}, $money");
        }

        return $this->done($data['send'] ? __('Sent') : __('Saved'));
    }

    /** Sent back to the department, with the reason. */
    public function giveBack(Request $request)
    {
        abort_unless($this->shares($request->user()), 403);
        $data = $request->validate(['year' => self::YEAR, 'department_id' => 'required|integer', 'reason' => 'required|string|max:300']);
        $this->stillOpen($data['year']);
        $plan = BudgetPlan::with('department')->where(['year' => $data['year'], 'department_id' => $data['department_id'], 'status' => 'sent'])->firstOrFail();
        $plan->update(['status' => 'returned', 'reason' => $data['reason']]);
        Notice::send($plan->written_by, "The budget of {$plan->department->name_en} for {$plan->year} came back to you: {$data['reason']}", "Bajeti ya {$plan->department->name_sw} ya {$plan->year} imerudishwa kwako: {$data['reason']}", 'budget', 'budget');

        return $this->done(__('Saved'));
    }

    /** The main amount and what each department is given out of it. */
    public function share(Request $request)
    {
        abort_unless($this->shares($request->user()), 403);
        $data = $request->validate(['year' => self::YEAR, 'total' => 'nullable|integer|min:0|max:100000000000', 'given' => 'present|array|max:200', 'given.*.department_id' => 'required|integer|distinct|exists:departments,id', 'given.*.amount' => 'required|integer|min:0|max:100000000000']);
        $sum = array_sum(array_column($data['given'], 'amount'));
        $total = ($data['total'] ?? 0) ?: null;
        if ($total !== null && $sum > $total) {
            $this->refuse('total', __('You have shared out TZS :more more than the main budget.', ['more' => number_format($sum - $total)]));
        }
        DB::transaction(function () use ($data, $total) {
            BudgetYear::firstOrCreate(['year' => $data['year']]);
            $head = BudgetYear::lockForUpdate()->firstWhere('year', $data['year']);
            abort_if($head->approved_at !== null, 409, __('This budget is approved. An administrator must open it again first.'));
            $head->update(['total' => $total]);
            foreach ($data['given'] as $g) {
                Budget::updateOrCreate(['year' => $data['year'], 'department_id' => $g['department_id']], ['amount' => $g['amount']]);
            }
        });
        AuditEntry::record('Changed budget', $data['year'].', TZS '.number_format($total ?? $sum));

        return $this->done(__('Saved'));
    }

    /** An administrator approves the budget of the year, or opens it again. */
    public function approve(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['year' => self::YEAR, 'approve' => 'required|boolean']);
        $given = Budget::with('department')->where('year', $data['year'])->where('amount', '>', 0)->get();
        abort_if($data['approve'] && $given->isEmpty(), 409, __('First give the departments their amounts.'));
        $head = BudgetYear::firstOrCreate(['year' => $data['year']]);
        if (($head->approved_at !== null) === $data['approve']) {
            return $this->done();
        }
        $head->update($data['approve'] ? ['approved_at' => now(), 'approved_by' => $request->user()->id] : ['approved_at' => null, 'approved_by' => null]);
        AuditEntry::record($data['approve'] ? 'Approved budget' : 'Opened budget again', (string) $data['year']);
        foreach ($data['approve'] ? $given : [] as $b) {
            $money = 'TZS '.number_format($b->amount);
            // Each team hears of its own amount only.
            $team = User::active()->with('department')->where('department_id', $b->department_id)->get()->filter->isStaff()->pluck('id');
            Notice::send($team, "The budget for {$data['year']} is approved. {$b->department->name_en}: $money", "Bajeti ya {$data['year']} imeidhinishwa. {$b->department->name_sw}: $money", 'budget', 'budget');
        }

        return $this->done($data['approve'] ? __('The budget is approved') : __('Saved'));
    }

    public function export(Request $request)
    {
        abort_unless($request->user()->seesFinance(), 403);
        $year = (int) $request->validate(['year' => self::YEAR])['year'];
        AuditEntry::record('Downloaded budget', (string) $year);
        $given = Budget::where('year', $year)->pluck('amount', 'department_id');
        $plans = BudgetPlan::where('year', $year)->get()->keyBy('department_id');
        $rows = Department::orderBy('id')->get()->flatMap(fn ($d) => [
            ...array_map(fn ($l) => [$d->name_sw, $l['name'], $l['quantity'], $l['price'], $l['quantity'] * $l['price'], null], $plans[$d->id]->lines ?? []),
            [$d->name_sw, 'JUMLA', null, null, $plans[$d->id]->amount ?? 0, (int) ($given[$d->id] ?? 0)],
        ]);
        $sum = (int) $given->sum();
        $total = BudgetYear::where('year', $year)->value('total') ?? $sum;

        return ExportController::csv("kdtc-bajeti-$year", ['Idara', 'Kitu', 'Idadi', 'Bei', 'Iliyoombwa TZS', 'Iliyopewa TZS'], [...$rows, ['KDTC', 'JUMLA YA IDARA', null, null, (int) $plans->sum('amount'), $sum], ['KDTC', 'BAKI LISILOGAWIWA', null, null, null, $total - $sum], ['KDTC', 'BAJETI KUU', null, null, null, $total]]);
    }

    private function shares(User $me): bool { return $me->isAdmin() || $me->handlesFinance(); }

    private function stillOpen(int $year): void
    {
        abort_if(BudgetYear::where('year', $year)->whereNotNull('approved_at')->exists(), 409, __('This budget is approved. An administrator must open it again first.'));
    }
}
