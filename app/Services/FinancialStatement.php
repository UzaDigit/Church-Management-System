<?php

namespace App\Services;

use App\Models\Contribution;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\Project;
use Carbon\CarbonImmutable;

/** Income and expenditure for a month, quarter, half year or year, on a cash basis: confirmed contributions and paid expenses. */
class FinancialStatement
{
    public const MONTHS = ['month' => 1, 'quarter' => 3, 'half' => 6, 'year' => 12];

    /** How many weeks, months, quarters or halves a year has. Weeks begin on Monday and are numbered as on a calendar (ISO), so some years have 53. */
    public static function last(string $type, int $year): int { return $type === 'week' ? CarbonImmutable::create($year, 6, 1)->isoWeeksInYear() : intdiv(12, self::MONTHS[$type]); }

    public function period(string $type, int $year, int $number): array
    {
        if ($type === 'week') {
            $from = CarbonImmutable::create($year, 1, 4)->startOfWeek(CarbonImmutable::MONDAY)->addWeeks($number - 1);

            return [$from, $from->addDays(6)];
        }
        $length = self::MONTHS[$type];
        $from = CarbonImmutable::create($year, 1, 1)->addMonths(($number - 1) * $length);

        return [$from, $from->addMonths($length)->subDay()];
    }

    /** Any two dates. When they are a whole month, quarter, half year or year, it is the report of that period. */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array { [$name, $before] = $this->frame($from, $to); return $this->make($name, $from, $to, $before); }

    /** The name of the period, and the same length of time before it. @return array{0: array, 1: array} */
    public function frame(CarbonImmutable $from, CarbonImmutable $to): array
    {
        foreach (self::MONTHS as $type => $length) {
            if ($from->day === 1 && ($from->month - 1) % $length === 0 && $from->addMonths($length)->subDay()->isSameDay($to)) {
                return [['type' => $type, 'year' => $from->year, 'number' => intdiv($from->month - 1, $length) + 1], [$from->subMonths($length), $from->subDay()]];
            }
        }

        return [['type' => 'dates', 'year' => $from->year, 'number' => 0], [$from->subDays((int) $from->diffInDays($to) + 1), $from->subDay()]];
    }

    /** From the first money ever recorded until today. */
    public function all(): array
    {
        $first = collect([Contribution::where('status', 'confirmed')->min('paid_on'), Expense::where('status', 'paid')->min('paid_on')])->filter()->min();

        return $this->between(CarbonImmutable::parse(min($first ?? now()->toDateString(), now()->toDateString())), CarbonImmutable::today());
    }

    public function build(string $type, int $year, int $number): array
    {
        [$from, $to] = $this->period($type, $year, $number);

        return $this->make(['type' => $type, 'year' => $year, 'number' => $number], $from, $to, [$type === 'week' ? $from->subWeek() : $from->subMonths(self::MONTHS[$type]), $from->subDay()]);
    }

    /** @param array $before the same length of time before it */
    private function make(array $name, CarbonImmutable $from, CarbonImmutable $to, array $before): array
    {
        $in = fn ($a, $b, $by) => $this->sums(Contribution::where('status', 'confirmed'), $a, $b, $by);
        $out = fn ($a, $b, $by) => $this->sums(Expense::where('status', 'paid'), $a, $b, $by);
        $start = CarbonImmutable::create(1970, 1, 1);

        [$income, $incomeBefore, $openIn] = [$in($from, $to, 'fund_id'), $in(...$before, by: 'fund_id'), $in($start, $from->subDay(), 'fund_id')];
        [$paid, $openOut] = [$out($from, $to, 'fund_id'), $out($start, $from->subDay(), 'fund_id')];
        [$spent, $spentBefore] = [$out($from, $to, 'project_id'), $out(...$before, by: 'project_id')];

        $funds = Fund::orderBy('id')->get()->map(function ($f) use ($income, $incomeBefore, $openIn, $paid, $openOut) {
            $opening = ($openIn[$f->id] ?? 0) - ($openOut[$f->id] ?? 0);

            return $f->only(['id', 'name_sw', 'name_en']) + ['opening' => $opening, 'in' => $income[$f->id] ?? 0, 'out' => $paid[$f->id] ?? 0, 'closing' => $opening + ($income[$f->id] ?? 0) - ($paid[$f->id] ?? 0), 'in_before' => $incomeBefore[$f->id] ?? 0];
        });
        $projects = Project::orderBy('id')->get()->map(fn ($p) => $p->only(['id', 'name_sw', 'name_en', 'nature']) + ['out' => $spent[$p->id] ?? 0, 'out_before' => $spentBefore[$p->id] ?? 0])
            // Expenses from before projects existed
            ->push(['id' => null, 'name_sw' => 'Bila mradi', 'name_en' => 'No project', 'nature' => 'other', 'out' => $spent[''] ?? 0, 'out_before' => $spentBefore[''] ?? 0])
            ->filter(fn ($p) => $p['out'] || $p['out_before'])->values();

        $months = collect();
        for ($first = $from->startOfMonth(); $first <= $to; $first = $first->addMonth()) {
            [$m, $end] = [$first->max($from), $first->endOfMonth()->min($to)];
            $months->push(['month' => $m->format('Y-m'), 'in' => array_sum($in($m, $end, 'fund_id')), 'out' => array_sum($out($m, $end, 'fund_id'))]);
        }

        return $name + [
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'before' => [$before[0]->toDateString(), $before[1]->toDateString()],
            'finished' => $to->toDateString() < now()->toDateString(), 'made_on' => now()->toDateString(),
            'opening' => $funds->sum('opening'), 'income' => $funds->sum('in'), 'income_before' => $funds->sum('in_before'),
            'spent' => $funds->sum('out'), 'spent_before' => array_sum($spentBefore), 'closing' => $funds->sum('closing'),
            'funds' => $funds, 'projects' => $projects, 'months' => $months, 'accounts' => app(Accounts::class)->period($from->toDateString(), $to->toDateString()),
            'waiting' => ['count' => Contribution::where('status', 'pending')->whereBetween('paid_on', [$from->toDateString(), $to->toDateString()])->count(), 'amount' => (int) Contribution::where('status', 'pending')->whereBetween('paid_on', [$from->toDateString(), $to->toDateString()])->sum('amount')],
            'unpaid' => ['count' => Expense::where('status', 'approved')->count(), 'amount' => (int) Expense::where('status', 'approved')->sum('amount')],
        ];
    }

    private function sums($query, CarbonImmutable $from, CarbonImmutable $to, string $by): array
    {
        return $query->whereBetween('paid_on', [$from->toDateString(), $to->toDateString()])->groupBy($by)->selectRaw("$by, sum(amount) as total")
            ->pluck('total', $by)->map(fn ($v) => (int) $v)->all();
    }

    public function rows(array $s): array
    {
        $rows = [['KDTC', 'Ripoti ya fedha', $s['from'], $s['to']], [], ['Salio la kuanzia', '', $s['opening']], [], ['MAPATO', 'Mfuko', 'Kipindi hiki', 'Kipindi kilichopita']];
        foreach ($s['funds'] as $f) { $rows[] = ['', $f['name_sw'], $f['in'], $f['in_before']]; }
        $rows = [...$rows, ['', 'Jumla ya mapato', $s['income'], $s['income_before']], [], ['MATUMIZI', 'Mradi', 'Kipindi hiki', 'Kipindi kilichopita']];
        foreach ($s['projects'] as $p) { $rows[] = ['', $p['name_sw'], $p['out'], $p['out_before']]; }
        $rows = [...$rows, ['', 'Jumla ya matumizi', $s['spent'], $s['spent_before']], [], ['Ziada au upungufu', '', $s['income'] - $s['spent']], ['Salio la kufunga', '', $s['closing']], [], ['MIFUKO', 'Mfuko', 'Salio la kuanzia', 'Mapato', 'Matumizi', 'Salio la kufunga']];
        foreach ($s['funds'] as $f) { $rows[] = ['', $f['name_sw'], $f['opening'], $f['in'], $f['out'], $f['closing']]; }
        if (count($s['accounts'] ?? [])) {
            $rows = [...$rows, [], ['AKAUNTI', 'Akaunti', 'Salio la kuanzia', 'Zilizoingia', 'Zilizotoka', 'Uhamisho', 'Salio la kufunga']];
            foreach ($s['accounts'] as $a) { $rows[] = ['', $a['name'], $a['opening'], $a['in'], $a['out'], $a['moved'], $a['closing']]; }
        }
        $rows = [...$rows, [], ['MIEZI', 'Mwezi', 'Mapato', 'Matumizi']];
        foreach ($s['months'] as $m) { $rows[] = ['', $m['month'], $m['in'], $m['out']]; }

        return $rows;
    }
}
