<?php

namespace App\Http\Controllers;

use Illuminate\Validation\Rule;
use App\Support\Choices;
use App\Models\Asset;
use App\Models\AuditEntry;
use App\Models\Expense;
use App\Services\Accounting;
use Illuminate\Http\Request;

class AssetController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->isStaff() || $request->user()->managesAssets(), 403);

        return Asset::orderBy('name')->get(['id', 'name', 'quantity', 'condition', 'department_id', 'value', 'note', 'got', 'got_on', 'life', 'expense_id'])->map(fn ($a) => $request->user()->seesFinance() || $request->user()->managesAssets() ? $a : $a->makeHidden(['expense_id']));
    }

    public function save(Request $request, ?Asset $asset = null)
    {
        abort_unless($request->user()->managesAssets(), 403);
        $data = $request->validate(['name' => 'required|string|max:160', 'quantity' => 'required|integer|min:0|max:1000000', 'condition' => ['required', Rule::in(Choices::open('conditions', $asset?->condition))], 'department_id' => 'nullable|exists:departments,id', 'value' => 'nullable|integer|min:0|max:100000000000', 'note' => 'nullable|string|max:300']);
        $more = $request->validate(['got' => 'nullable|in:owned,given,bought', 'got_on' => 'nullable|required_if:got,given|date_format:Y-m-d|before_or_equal:today', 'life' => 'nullable|integer|min:1|max:100', 'expense_id' => ['nullable', 'required_if:got,bought', 'integer', Rule::exists('expenses', 'id')->where('status', 'paid')]],
            ['got_on.required_if' => __('Write the day it was given.'), 'expense_id.required_if' => __('Choose the expense it was bought with.')]);
        if (isset($more['got'])) {
            $bought = $more['got'] === 'bought';
            $data += ['got' => $more['got'], 'got_on' => $bought ? null : $more['got_on'] ?? null, 'life' => $more['life'] ?? null, 'expense_id' => $bought ? $more['expense_id'] : null];
            if ($bought) {
                $expense = Expense::findOrFail($more['expense_id']);
                $left = $expense->amount - (int) Asset::where('expense_id', $expense->id)->when($asset?->exists, fn ($q) => $q->whereKeyNot($asset->id))->sum('value');
                if (($data['value'] ?? 0) > $left) {
                    $this->refuse('value', __('The value is more than what is left of that expense: TZS :n.', ['n' => number_format($left)]));
                }
                $data['value'] ??= $left;
                $expense->update(['category' => Accounting::PROPERTY]);
            }
        }
        $asset?->exists ? $asset->update($data) : Asset::create($data);
        AuditEntry::record('Saved property', $data['name']);

        return $this->done(__('Saved'));
    }

    /** Paid expenses the property may have been bought with. */
    public function bills(Request $request)
    {
        abort_unless($request->user()->managesAssets(), 403);

        return Expense::where('status', 'paid')->latest('paid_on')->limit(200)->get(['id', 'description', 'amount', 'paid_on', 'category']);
    }

    public function destroy(Request $request, Asset $asset)
    {
        abort_unless($request->user()->managesAssets(), 403);
        $asset->delete();
        AuditEntry::record('Removed property', $asset->name);

        return $this->done(__('Removed'));
    }
}
