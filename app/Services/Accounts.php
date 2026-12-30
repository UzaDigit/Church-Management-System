<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Contribution;
use App\Models\Expense;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What each account holds. The opening balance is what it held on its opening day; from that day on, confirmed contributions and
 * transfers come in, paid expenses and transfers go out. Loans and their payments (debts) are counted with the transfers. Anything dated before the opening day is already inside the opening balance.
 */
class Accounts
{
    /** @return array<string, array<int, int>> in, out, moved_in and moved_out of each account between two days, both included */
    public function sums(?string $from = null, ?string $to = null): array
    {
        $of = fn ($table, $column, $day, $fits) => DB::table($table)->join('accounts', 'accounts.id', '=', "$table.$column")->where($fits)->whereColumn("$table.$day", '>=', 'accounts.opening_on')
            ->when($from, fn ($q) => $q->where("$table.$day", '>=', $from))->when($to, fn ($q) => $q->where("$table.$day", '<=', $to))
            ->groupBy("$table.$column")->selectRaw("$table.$column as id, sum($table.amount) as total")->pluck('total', 'id')->map(fn ($v) => (int) $v)->all();

        // Money borrowed and lent money returned come in; money lent and loans paid back go out.
        $debt = function (string $kind, bool $payment) use ($from, $to) {
            [$table, $day] = $payment ? ['debt_payments', 'paid_on'] : ['debts', 'began_on'];

            return DB::table($table)->join('accounts', 'accounts.id', '=', "$table.account_id")->when($payment, fn ($q) => $q->join('debts', 'debts.id', '=', 'debt_payments.debt_id'))->where('debts.kind', $kind)->whereColumn("$table.$day", '>=', 'accounts.opening_on')
                ->when($from, fn ($q) => $q->where("$table.$day", '>=', $from))->when($to, fn ($q) => $q->where("$table.$day", '<=', $to))->groupBy("$table.account_id")->selectRaw("$table.account_id as id, sum($table.amount) as total")->pluck('total', 'id')->map(fn ($v) => (int) $v)->all();
        };
        $add = function (array ...$lists) { $all = []; foreach ($lists as $l) { foreach ($l as $id => $v) { $all[$id] = ($all[$id] ?? 0) + $v; } } return $all; };

        return [
            'in' => $of('contributions', 'account_id', 'paid_on', ['contributions.status' => 'confirmed']), 'out' => $of('expenses', 'account_id', 'paid_on', ['expenses.status' => 'paid']),
            'moved_in' => $add($of('account_moves', 'to_id', 'moved_on', ['account_moves.cancelled' => false]), $debt('owe', false), $debt('due', true)),
            'moved_out' => $add($of('account_moves', 'from_id', 'moved_on', ['account_moves.cancelled' => false]), $debt('due', false), $debt('owe', true)),
        ];
    }

    /** @return array<int, int> */
    public function balances(?string $to = null): array
    {
        $s = $this->sums(null, $to);

        return Account::pluck('opening_balance', 'id')->map(fn ($open, $id) => (int) $open + $this->net($s, $id))->all();
    }

    private function net(array $s, int $id): int { return ($s['in'][$id] ?? 0) + ($s['moved_in'][$id] ?? 0) - ($s['out'][$id] ?? 0) - ($s['moved_out'][$id] ?? 0); }

    /** One row for each account that existed in the period. An account opened inside it begins with its opening balance. */
    public function period(string $from, string $to): Collection
    {
        $before = $this->sums(null, date('Y-m-d', strtotime("$from -1 day")));
        $now = $this->sums($from, $to);

        return Account::orderBy('id')->where('opening_on', '<=', $to)->get()->map(function (Account $a) use ($before, $now) {
            $opening = $a->opening_balance + $this->net($before, $a->id);
            $of = fn ($k) => $now[$k][$a->id] ?? 0;

            return $a->only(['id', 'name', 'method', 'number']) + ['opening' => $opening, 'in' => $of('in'), 'out' => $of('out'), 'moved' => $of('moved_in') - $of('moved_out'), 'closing' => $opening + $this->net($now, $a->id)];
        })->toBase();
    }

    /** Every movement of one account in a period, oldest first, with the balance after each. */
    public function ledger(Account $a, string $from, string $to): array
    {
        $first = max($from, $a->opening_on);
        $opening = $a->opening_balance + $this->net($this->sums(null, date('Y-m-d', strtotime("$first -1 day"))), $a->id);
        $rows = Contribution::with(['user:id,name', 'fund:id,name_sw,name_en'])->where('account_id', $a->id)->where('status', 'confirmed')->whereBetween('paid_on', [$first, $to])->get()->toBase()
            ->map(fn ($c) => ['kind' => 'in', 'day' => $c->paid_on, 'who' => $c->payer(), 'what_sw' => $c->fund->name_sw, 'what_en' => $c->fund->name_en, 'reference' => trim("$c->receipt_no $c->reference"), 'amount' => $c->amount, 'at' => $c->id])
            ->concat(Expense::where('account_id', $a->id)->where('status', 'paid')->whereBetween('paid_on', [$first, $to])->get()->toBase()
                ->map(fn ($e) => ['kind' => 'out', 'day' => $e->paid_on, 'who' => null, 'what_sw' => $e->description, 'what_en' => $e->description, 'reference' => '', 'amount' => -$e->amount, 'at' => $e->id]))
            ->concat(\App\Models\AccountMove::with(['from:id,name', 'to:id,name'])->where('cancelled', false)->where(fn ($q) => $q->where('from_id', $a->id)->orWhere('to_id', $a->id))->whereBetween('moved_on', [$first, $to])->get()->toBase()
                ->map(fn ($m) => ['kind' => 'move', 'day' => $m->moved_on, 'who' => null, 'what_sw' => $m->to_id === $a->id ? 'Kutoka '.$m->from->name : 'Kwenda '.$m->to->name, 'what_en' => $m->to_id === $a->id ? 'From '.$m->from->name : 'To '.$m->to->name, 'reference' => (string) $m->reference, 'amount' => $m->to_id === $a->id ? $m->amount : -$m->amount, 'at' => $m->id]))
            ->concat(\App\Models\Debt::where('account_id', $a->id)->whereBetween('began_on', [$first, $to])->get()->toBase()
                ->map(fn ($d) => ['kind' => 'debt', 'day' => $d->began_on, 'who' => $d->name, 'what_sw' => $d->kind === 'owe' ? 'Mkopo uliopokelewa' : 'Fedha zilizokopeshwa', 'what_en' => $d->kind === 'owe' ? 'Loan received' : 'Money lent', 'reference' => '', 'amount' => $d->kind === 'owe' ? $d->amount : -$d->amount, 'at' => $d->id]))
            ->concat(\App\Models\DebtPayment::with('debt')->where('account_id', $a->id)->whereBetween('paid_on', [$first, $to])->get()->toBase()
                ->map(fn ($p) => ['kind' => 'debt', 'day' => $p->paid_on, 'who' => $p->debt->name, 'what_sw' => $p->debt->kind === 'owe' ? 'Kulipa deni' : 'Deni lililorudishwa', 'what_en' => $p->debt->kind === 'owe' ? 'Debt paid' : 'Debt returned', 'reference' => '', 'amount' => $p->debt->kind === 'owe' ? -$p->amount : $p->amount, 'at' => $p->id]))
            ->sortBy([['day', 'asc'], ['at', 'asc']])->values();
        $left = $opening;

        return ['account' => $a->only(['id', 'name', 'method', 'number', 'holder']), 'from' => $first, 'to' => $to, 'opening' => $opening,
            'rows' => $rows->map(function ($r) use (&$left) { $left += $r['amount']; unset($r['at']); return $r + ['balance' => $left]; })->all(), 'closing' => $left];
    }

    /** Money recorded without its account since the first account was opened. */
    public function loose(): array
    {
        $since = Account::min('opening_on');
        if (! $since) {
            return [];
        }

        return Contribution::with('user:id,name')->where('status', 'confirmed')->whereNull('account_id')->where('paid_on', '>=', $since)->latest('paid_on')->limit(100)->get()->toBase()
            ->map(fn ($c) => ['type' => 'contribution', 'id' => $c->id, 'day' => $c->paid_on, 'name' => $c->payer(), 'how' => trim("$c->method $c->reference"), 'amount' => $c->amount])
            ->concat(Expense::where('status', 'paid')->whereNull('account_id')->where('paid_on', '>=', $since)->latest('paid_on')->limit(100)->get()->toBase()
                ->map(fn ($e) => ['type' => 'expense', 'id' => $e->id, 'day' => $e->paid_on, 'name' => $e->description, 'how' => '', 'amount' => -$e->amount]))->sortByDesc('day')->values()->all();
    }

    /**
     * The account money was paid into, and with it the method. $giving = only those members may pay into.
     *
     * @return array{account_id: ?int, method: string}|null null when an account must be chosen
     */
    public static function place(?int $id, ?string $method, bool $giving): ?array
    {
        $open = Account::open()->when($giving, fn ($q) => $q->where('for_giving', true))->get();
        if ($id) {
            $a = $open->firstWhere('id', $id);

            return $a ? ['account_id' => $a->id, 'method' => $a->method] : null;
        }
        if ($method === 'Cash') {
            $box = Account::open()->where('method', 'Cash')->get();   // handed to the treasurer: the cash box, when there is exactly one

            return ['account_id' => $box->count() === 1 ? $box[0]->id : null, 'method' => 'Cash'];
        }

        return $open->where('method', '!=', 'Cash')->isEmpty() && filled($method) ? ['account_id' => null, 'method' => $method] : null;
    }
}
