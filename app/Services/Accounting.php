<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Contribution;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\Pledge;
use App\Support\Choices;
use Carbon\CarbonImmutable;

/**
 * The income statement, the cash flow statement and the balance sheet, worked out from what is recorded: nothing is entered twice.
 * Money counts on the day it was received or paid. Property bought is not a cost of that day: it stands on the balance sheet and
 * loses its value over the years it serves. What was already there when the books began (opening balances, older property and debts)
 * is shown apart, never as income. The three always agree: see check().
 */
class Accounting
{
    /** The kind of expense that buys property. */
    public const PROPERTY = 'property';

    public const STATEMENTS = ['income', 'cash', 'balance'];

    public function __construct(private Accounts $accounts, private FinancialStatement $statement) {}

    /** The first day anything was recorded. */
    public function first(): CarbonImmutable
    {
        $day = collect([Contribution::where('status', 'confirmed')->min('paid_on'), Expense::where('status', 'paid')->min('paid_on'), Account::min('opening_on'), Debt::min('began_on')])->filter()->min();

        return CarbonImmutable::parse(min($day ?? now()->toDateString(), now()->toDateString()));
    }

    /** Without dates: from the first record until today. Then there is nothing before it to compare with. */
    public function build(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $all = ! $from;
        [$from, $to] = [$from ?? $this->first(), $to ?? CarbonImmutable::today()];
        [$name, $before] = $all ? [['type' => 'dates', 'year' => $from->year, 'number' => 0], null] : $this->statement->frame($from, $to);
        $end = $to->isFuture() ? CarbonImmutable::today()->max($from) : $to;   // a period that is not over ends today
        $now = $this->figures($from->toDateString(), $end->toDateString(), $all);
        $was = $before ? $this->figures($before[0]->toDateString(), $before[1]->toDateString()) : null;

        return $name + ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'end' => $end->toDateString(), 'before' => $before ? [$before[0]->toDateString(), $before[1]->toDateString()] : null, 'start' => $from->subDay()->toDateString(),
            'finished' => $to->lt(CarbonImmutable::today()), 'made_on' => now()->toDateString(),
            'sums' => ['income' => $now['income_total'], 'expenses' => $now['cost_total'], 'surplus' => $now['surplus'], 'cash' => $now['cash_end'], 'assets' => $now['close']['assets'], 'owed' => $now['close']['owe'], 'net' => $now['close']['net']],
            'income' => $this->incomeRows($now, $was), 'cash' => $this->cashRows($now, $was), 'balance' => $this->balanceRows($now, $all), 'agrees' => $this->check($now), 'notes' => $this->notes($end->toDateString())];
    }

    // ---------- Figures ----------

    private function figures(string $from, string $to, bool $all = false): array
    {
        $eve = date('Y-m-d', strtotime("$from -1 day"));
        $in = Contribution::where('status', 'confirmed')->whereBetween('paid_on', [$from, $to])->groupBy('fund_id')->selectRaw('fund_id, sum(amount) as total')->pluck('total', 'fund_id')->map(fn ($v) => (int) $v)->all();
        $out = [];
        foreach (Expense::where('status', 'paid')->whereBetween('paid_on', [$from, $to])->groupBy('category')->selectRaw('category, sum(amount) as total')->get() as $r) {
            $out[$r->category ?? ''] = (int) $r->total;
        }
        $bought = $out[self::PROPERTY] ?? 0;
        unset($out[self::PROPERTY]);
        $given = (int) Asset::where('got', 'given')->whereBetween('got_on', [$from, $to])->sum('value');
        $worn = $this->worn($to) - $this->worn($eve);
        $debts = fn (string $kind) => (int) Debt::where('kind', $kind)->whereNotNull('account_id')->whereBetween('began_on', [$from, $to])->sum('amount');
        $paid = fn (string $kind) => (int) DebtPayment::whereBetween('paid_on', [$from, $to])->whereHas('debt', fn ($q) => $q->where('kind', $kind))->sum('amount');

        $x = ['in' => $in, 'out' => $out, 'bought' => $bought, 'given' => $given, 'worn' => $worn, 'borrowed' => $debts('owe'), 'repaid' => $paid('owe'), 'lent' => $debts('due'), 'returned' => $paid('due')];
        $x['income_total'] = array_sum($in) + $given;
        $x['cost_total'] = array_sum($out) + $worn;
        $x['surplus'] = $x['income_total'] - $x['cost_total'];
        $x['operating'] = array_sum($in) - array_sum($out);
        $x['investing'] = $x['returned'] - $x['lent'] - $bought;
        $x['financing'] = $x['borrowed'] - $x['repaid'];
        // Over all dates the books begin at nothing, so everything that was already there is seen as brought in.
        $nothing = ['cash' => 0, 'net' => 0];
        $x['open'] = $all ? $nothing : $this->position($eve);
        $x['close'] = $this->position($to);
        $x['cash_end'] = $x['close']['cash'];
        $x['cash_entered'] = $x['close']['cash'] - $x['open']['cash'] - $x['operating'] - $x['investing'] - $x['financing'];
        $x['entered'] = $x['close']['net'] - $x['open']['net'] - $x['surplus'];

        return $x;
    }

    /** What KDTC has and owes at the end of one day. */
    public function position(string $day): array
    {
        $since = Account::min('opening_on');
        $sum = fn ($q) => (int) $q->sum('amount');
        $gifts = fn () => Contribution::where('status', 'confirmed')->where('paid_on', '<=', $day);
        $bills = fn () => Expense::where('status', 'paid')->where('paid_on', '<=', $day);
        $books = [];
        if ($since && $day >= $since) {
            $books = $this->accounts->period($day, $day)->map(fn ($a) => ['name' => $a['name'], 'amount' => $a['closing']])->all();
            $loose = $sum($gifts()->whereNull('account_id')->where('paid_on', '>=', $since)) - $sum($bills()->whereNull('account_id')->where('paid_on', '>=', $since));
        } else {
            $loose = $sum($gifts()) - $sum($bills());   // before there were accounts
        }
        $cost = (int) Asset::where('got', '!=', 'bought')->where(fn ($q) => $q->whereNull('got_on')->orWhere('got_on', '<=', $day))->sum('value') + $sum($bills()->where('category', self::PROPERTY));
        $debt = fn (string $kind) => (int) Debt::where('kind', $kind)->where('began_on', '<=', $day)->sum('amount') - (int) DebtPayment::where('paid_on', '<=', $day)->whereHas('debt', fn ($q) => $q->where('kind', $kind))->sum('amount');
        $x = ['accounts' => $books, 'loose' => $loose, 'cash' => array_sum(array_column($books, 'amount')) + $loose, 'cost' => $cost, 'worn' => $this->worn($day), 'due' => $debt('due'), 'owe' => $debt('owe')];
        $x['assets'] = $x['cash'] + $x['due'] + $x['cost'] - $x['worn'];
        $x['net'] = $x['assets'] - $x['owe'];

        return $x;
    }

    /** The value property has lost until a day, in equal parts over the years it serves. */
    private function worn(string $day): int
    {
        return (int) Asset::with('expense:id,paid_on')->whereNotNull('life')->where('life', '>', 0)->where('value', '>', 0)->get()->sum(function (Asset $a) use ($day) {
            $start = $a->got === 'bought' ? $a->expense?->paid_on : $a->got_on;
            if (! $start || $start >= $day) {
                return 0;
            }
            $days = (strtotime("$day 12:00") - strtotime("$start 12:00")) / 86400;

            return min($a->value, (int) round($a->value * $days / ($a->life * 365.25)));
        });
    }

    /** Assets = debts + net assets, and the cash at the end is the cash of the accounts. */
    private function check(array $x): bool
    {
        return $x['close']['assets'] === $x['close']['owe'] + $x['open']['net'] + $x['surplus'] + $x['entered'] && $x['close']['cash'] === $x['open']['cash'] + $x['operating'] + $x['investing'] + $x['financing'] + $x['cash_entered'];
    }

    // ---------- Rows: the same for the screen, Word and Excel. kind: head, line, total, mark (the result) ----------

    private function row(string $kind, string $sw, string $en, ?int $now = null, ?int $before = null, ?array $src = null): array { return ['kind' => $kind, 'sw' => $sw, 'en' => $en, 'now' => $now, 'before' => $before] + ($src ? ['src' => $src] : []); }

    private function gifts(array $n, ?array $b): array
    {
        return Fund::orderBy('id')->get()->filter(fn ($f) => ($n['in'][$f->id] ?? 0) || ($b['in'][$f->id] ?? 0))->map(fn ($f) => $this->row('line', $f->name_sw, $f->name_en ?: $f->name_sw, $n['in'][$f->id] ?? 0, $b['in'][$f->id] ?? 0, ['income', ['fund' => $f->id]]))->values()->all();
    }

    private function costs(array $n, ?array $b, int $sign = 1): array
    {
        $rows = [];
        foreach ([...array_keys(Choices::all()['expense_kinds']), ''] as $k) {
            if ($k !== self::PROPERTY && (($n['out'][$k] ?? 0) || ($b['out'][$k] ?? 0))) {
                $rows[] = $this->row('line', $k === '' ? 'Aina haijawekwa' : Choices::word('expense_kinds', $k, 'sw'), $k === '' ? 'Kind not chosen yet' : Choices::word('expense_kinds', $k, 'en'), $sign * ($n['out'][$k] ?? 0), $sign * ($b['out'][$k] ?? 0), ['spent', ['kind' => $k === '' ? 'none' : $k]]);
            }
        }

        return $rows;
    }

    /** A line only when one of its two figures is not nothing. */
    private function some(string $sw, string $en, int $now, ?int $before): array { return $now || $before ? [$this->row('line', $sw, $en, $now, $before)] : []; }

    private function incomeRows(array $n, ?array $b): array
    {
        return [$this->row('head', 'Mapato', 'Income'), ...$this->gifts($n, $b), ...$this->some('Mali iliyotolewa kwa KDTC', 'Property given to KDTC', $n['given'], $b['given'] ?? 0),
            $this->row('total', 'Jumla ya mapato', 'Total income', $n['income_total'], $b['income_total'] ?? 0),
            $this->row('head', 'Matumizi', 'Expenses'), ...$this->costs($n, $b), ...$this->some('Uchakavu wa mali', 'Depreciation of property', $n['worn'], $b['worn'] ?? 0),
            $this->row('total', 'Jumla ya matumizi', 'Total expenses', $n['cost_total'], $b['cost_total'] ?? 0),
            $this->row('mark', $n['surplus'] >= 0 ? 'Ziada' : 'Upungufu', $n['surplus'] >= 0 ? 'Surplus' : 'Shortfall', $n['surplus'], $b['surplus'] ?? 0)];
    }

    private function cashRows(array $n, ?array $b): array
    {
        return [$this->row('head', 'Shughuli za kila siku', 'Operating activities'), ...$this->gifts($n, $b), ...$this->costs($n, $b, -1),
            $this->row('total', 'Fedha halisi kutoka shughuli za kila siku', 'Net cash from operating activities', $n['operating'], $b['operating'] ?? 0),
            $this->row('head', 'Uwekezaji', 'Investing activities'), $this->row('line', 'Kununua mali', 'Property bought', -$n['bought'], -($b['bought'] ?? 0), $n['bought'] ? ['spent', ['kind' => self::PROPERTY]] : null), ...$this->some('Fedha zilizokopeshwa', 'Money lent', -$n['lent'], -($b['lent'] ?? 0)), ...$this->some('Fedha zilizorudishwa kwa KDTC', 'Lent money returned', $n['returned'], $b['returned'] ?? 0),
            $this->row('total', 'Fedha halisi kutoka uwekezaji', 'Net cash from investing activities', $n['investing'], $b['investing'] ?? 0),
            $this->row('head', 'Mikopo', 'Financing activities'), $this->row('line', 'Mikopo iliyopokelewa', 'Loans received', $n['borrowed'], $b['borrowed'] ?? 0), $this->row('line', 'Mikopo iliyolipwa', 'Loans paid back', -$n['repaid'], -($b['repaid'] ?? 0)),
            $this->row('total', 'Fedha halisi kutoka mikopo', 'Net cash from financing activities', $n['financing'], $b['financing'] ?? 0),
            $this->row('total', 'Ongezeko au pungufu la fedha', 'Change in cash', $n['operating'] + $n['investing'] + $n['financing'], ($b['operating'] ?? 0) + ($b['investing'] ?? 0) + ($b['financing'] ?? 0)),
            $this->row('line', 'Fedha mwanzoni', 'Cash at the start', $n['open']['cash'], $b['open']['cash'] ?? 0),
            ...$this->some('Salio za kuanzia za akaunti', 'Opening balances of accounts', $n['cash_entered'], $b['cash_entered'] ?? 0),
            $this->row('mark', 'Fedha mwishoni', 'Cash at the end', $n['cash_end'], $b['cash_end'] ?? 0)];
    }

    /** Here "before" is the evening before the first day. */
    private function balanceRows(array $n, bool $all): array
    {
        [$c, $o] = [$n['close'], $all ? [] : $n['open']];
        $old = array_column($o['accounts'] ?? [], 'amount', 'name');
        $books = array_map(fn ($a) => $this->row('line', $a['name'], $a['name'], $a['amount'], $old[$a['name']] ?? 0), $c['accounts']);

        return [$this->row('head', 'Mali na fedha', 'Assets'), ...$books, ...$this->some($c['accounts'] ? 'Fedha zisizo na akaunti' : 'Fedha taslimu na benki', $c['accounts'] ? 'Money without an account' : 'Cash and bank', $c['loose'], $o['loose'] ?? 0),
            ...$this->some('Fedha tunazodai', 'Money owed to KDTC', $c['due'], $o['due'] ?? 0), ...$this->some('Mali, kwa bei ya kununua', 'Property, at cost', $c['cost'], $o['cost'] ?? 0), ...$this->some('Toa: uchakavu wa mali', 'Less: depreciation of property', -$c['worn'], -($o['worn'] ?? 0)),
            $this->row('total', 'Jumla ya mali', 'Total assets', $c['assets'], $o['assets'] ?? 0),
            $this->row('head', 'Madeni', 'Liabilities'), $this->row('line', 'Mikopo na madeni ya kulipa', 'Loans and debts to pay', $c['owe'], $o['owe'] ?? 0), $this->row('total', 'Jumla ya madeni', 'Total liabilities', $c['owe'], $o['owe'] ?? 0),
            $this->row('head', 'Mali halisi ya KDTC', 'Net assets'), $this->row('line', 'Mwanzoni mwa kipindi', 'At the start of the period', $n['open']['net'], null), ...($n['entered'] ? [$this->row('line', 'Yaliyokuwepo kabla ya kuanza kurekodi', 'Already there when recording began', $n['entered'], null)] : []),
            $this->row('line', $n['surplus'] >= 0 ? 'Ziada ya kipindi' : 'Upungufu wa kipindi', $n['surplus'] >= 0 ? 'Surplus of the period' : 'Shortfall of the period', $n['surplus'], null), $this->row('total', 'Jumla ya mali halisi', 'Total net assets', $c['net'], $o['net'] ?? 0),
            $this->row('mark', 'Madeni na mali halisi', 'Liabilities and net assets', $c['owe'] + $c['net'], ($o['owe'] ?? 0) + ($o['net'] ?? 0))];
    }

    /** @return array<int, array{en: string, sw: string}> what a reader must know, and what is not in the figures */
    private function notes(string $day): array
    {
        $tzs = fn ($n) => 'TZS '.number_format($n);
        $notes = [['en' => 'Money counts on the day it was received or paid. Only confirmed contributions and paid expenses are included.', 'sw' => 'Fedha inahesabiwa siku ilipopokelewa au kulipwa. Ni michango iliyothibitishwa na matumizi yaliyolipwa tu.']];
        if (Asset::exists() || Expense::where('category', self::PROPERTY)->exists()) {
            $notes[] = ['en' => 'Property is shown at cost, less equal parts for each year it serves. Property without years keeps its value.', 'sw' => 'Mali inaonyeshwa kwa bei yake, ikipungua sawasawa kwa miaka ya matumizi. Mali isiyowekewa miaka haipungui.'];
        }
        if ($n = (int) Expense::where('status', 'approved')->sum('amount')) {
            $notes[] = ['en' => 'Not included: approved but not yet paid, '.$tzs($n).'.', 'sw' => 'Haijajumuishwa: yaliyoidhinishwa lakini hayajalipwa, '.$tzs($n).'.'];
        }
        if ($n = (int) Contribution::where('status', 'pending')->where('paid_on', '<=', $day)->sum('amount')) {
            $notes[] = ['en' => 'Not included: contributions waiting to be confirmed, '.$tzs($n).'.', 'sw' => 'Haijajumuishwa: michango inayosubiri kuthibitishwa, '.$tzs($n).'.'];
        }
        if ($n = (int) Pledge::where('cancelled', false)->get()->sum(fn ($p) => max(0, $p->amount - $p->paid()))) {
            $notes[] = ['en' => 'Not included: pledges not yet paid, '.$tzs($n).'.', 'sw' => 'Haijajumuishwa: ahadi ambazo hazijalipwa, '.$tzs($n).'.'];
        }
        if ($n = Asset::whereNull('value')->count()) {
            $notes[] = ['en' => "Not included: $n items of property without a value.", 'sw' => "Haijajumuishwa: mali $n zisizo na thamani."];
        }

        return $notes;
    }
}
