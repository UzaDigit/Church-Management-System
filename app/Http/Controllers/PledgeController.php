<?php

namespace App\Http\Controllers;

use App\Models\Pledge;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PledgeController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user();
        $all = $request->boolean('all') && $me->seesFinance();

        return Pledge::with('user:id,name,phone,email')->where('cancelled', false)->when(! $all, fn ($q) => $q->where('user_id', $me->id))->orderBy('due_on')->limit(500)->get()
            ->map(function (Pledge $p) use ($me, $all) {
                $row = $p->only(['id', 'fund_id', 'amount', 'pledged_on', 'due_on']) + ['name' => $p->user->name, 'mine' => $p->user_id === $me->id, 'paid' => $p->paid(), 'waiting' => $p->waiting()];
                // Past its day and not paid: whoever handles the money, and administrators, may contact the person.
                $late = $p->due_on < now()->toDateString() && $row['paid'] + $row['waiting'] < $p->amount;

                return $row + ($all && $late && ($me->isAdmin() || $me->handlesFinance()) ? ['contact' => ['phone' => $p->user->phone, 'email' => $p->user->email]] : []);
            });
    }

    public function store(Request $request)
    {
        $data = $request->validate(['fund_id' => ['required', Rule::exists('funds', 'id')->where('is_open', true)], 'amount' => 'required|integer|min:1000|max:10000000000', 'due_on' => 'required|date_format:Y-m-d|after_or_equal:today']);
        $open = Pledge::where('user_id', $request->user()->id)->where('fund_id', $data['fund_id'])->where('cancelled', false)->get()->first(fn ($p) => $p->paid() < $p->amount);
        if ($open) {
            $this->refuse('fund_id', __('You already have an open pledge for this fund.'));
        }
        Pledge::create($data + ['user_id' => $request->user()->id, 'pledged_on' => now()->toDateString()]);
        $what = $request->user()->name.', TZS '.number_format($data['amount']);
        Notice::send(User::office('finance_handle'), "New pledge: $what, by {$data['due_on']}", "Ahadi mpya: $what, hadi {$data['due_on']}", 'finance', 'pledge_new');

        return $this->done(__('Pledge saved. Thank you.'));
    }

    public function destroy(Request $request, Pledge $pledge)
    {
        abort_unless($pledge->user_id === $request->user()->id, 403);
        $pledge->update(['cancelled' => true]);

        return $this->done(__('Removed'));
    }
}
