<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Budget;
use App\Models\Centre;
use App\Models\Contribution;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\Pledge;
use App\Models\Project;
use App\Models\PrayerRequest;
use App\Models\StudyClass;
use App\Models\Task;
use App\Models\Testimony;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Totals for a period. It holds no giver's name: who gave what stays in the contributions list. */
class ReportBuilder
{
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'finance' => $this->finance($from, $to), 'members' => $this->members($from, $to), 'activities' => $this->activities($from, $to), 'community' => $this->community($from, $to)];
    }

    private function between($query, string $column, CarbonImmutable $from, CarbonImmutable $to)
    {
        return $query->whereBetween($column, [$from->toDateString(), $to->toDateString()]);
    }

    private function months(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $months = collect();
        for ($m = $from->startOfMonth(); $m <= $to; $m = $m->addMonth()) {
            $months->push($m->format('Y-m'));
        }

        return $months;
    }

    private function finance(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $gifts = fn ($a = null, $b = null) => $this->between(Contribution::where('status', 'confirmed'), 'paid_on', $a ?? $from, $b ?? $to);
        $spent = fn ($a = null, $b = null) => $this->between(Expense::where('status', 'paid'), 'paid_on', $a ?? $from, $b ?? $to);
        $days = (int) $from->diffInDays($to) + 1;
        [$pFrom, $pTo] = [$from->subDays($days), $from->subDay()];
        $byMonth = fn ($q) => $q->groupBy('paid_on')->selectRaw('paid_on, sum(amount) as total')->get()->groupBy(fn ($r) => substr($r->paid_on, 0, 7))->map(fn ($g) => (int) $g->sum('total'));
        [$in, $out] = [$byMonth($gifts()), $byMonth($spent())];
        $sumBy = fn ($q, $column) => $q->groupBy($column)->selectRaw("$column, sum(amount) as total")->pluck('total', $column)->map(fn ($v) => (int) $v);
        [$fundIn, $fundOut, $deptOut] = [$sumBy($gifts(), 'fund_id'), $sumBy($spent(), 'fund_id'), $sumBy($spent(), 'department_id')];
        $projectOut = $sumBy($spent(), 'project_id');
        $budget = Budget::where('year', $to->year)->pluck('amount', 'department_id');
        $pledges = Pledge::where('cancelled', false)->get();

        return [
            'received' => (int) $gifts()->sum('amount'), 'spent' => (int) $spent()->sum('amount'),
            'received_before' => (int) $gifts($pFrom, $pTo)->sum('amount'), 'spent_before' => (int) $spent($pFrom, $pTo)->sum('amount'),
            'before' => [$pFrom->toDateString(), $pTo->toDateString()],
            'gifts' => $gifts()->count(), 'givers' => $gifts()->whereNotNull('user_id')->distinct()->count('user_id'),
            'months' => $this->months($from, $to)->map(fn ($m) => ['month' => $m, 'in' => $in[$m] ?? 0, 'out' => $out[$m] ?? 0]),
            'funds' => Fund::orderBy('id')->get()->map(fn ($f) => $f->only(['name_sw', 'name_en', 'goal']) + ['received' => $fundIn[$f->id] ?? 0, 'spent' => $fundOut[$f->id] ?? 0, 'balance' => $f->balance()]),
            'methods' => $sumBy($gifts(), 'method')->sortDesc()->map(fn ($v, $k) => ['label' => $k, 'value' => $v])->values(),
            'departments' => Department::orderBy('id')->get()->map(fn ($d) => $d->only(['name_sw', 'name_en']) + ['spent' => $deptOut[$d->id] ?? 0, 'budget' => (int) ($budget[$d->id] ?? 0)]),
            'projects' => Project::orderBy('id')->get()->map(fn ($p) => $p->only(['name_sw', 'name_en', 'nature', 'budget']) + ['spent' => $projectOut[$p->id] ?? 0, 'spent_all' => (int) $p->expenses()->where('status', 'paid')->sum('amount')]),
            'budget_year' => $to->year,
            'pledged' => (int) $pledges->sum('amount'), 'pledges_paid' => (int) $pledges->sum(fn ($p) => $p->paid()), 'pledges' => $pledges->count(),
        ];
    }

    private function members(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $active = User::active()->get(['id', 'region', 'department_id', 'centre_id', 'weeks_completed', 'joined_on', 'completed_on']);
        $count = fn (string $field) => $active->countBy(fn ($u) => $u->$field ?? '');
        [$departments, $centres] = [$count('department_id'), $count('centre_id')];
        $upTo = $to->toDateString();

        return [
            'active' => $active->count(), 'pending' => User::where('status', 'pending')->count(), 'suspended' => User::where('status', 'suspended')->count(),
            'joined' => $active->whereBetween('joined_on', [$from->toDateString(), $upTo])->count(),
            'graduated' => $active->whereNotNull('completed_on')->whereBetween('completed_on', [$from->toDateString(), $upTo])->count(),
            'growth' => $this->months($from, $to)->map(fn ($m) => ['month' => $m, 'joined' => $active->filter(fn ($u) => substr((string) $u->joined_on, 0, 7) === $m)->count(), 'total' => $active->filter(fn ($u) => $u->joined_on && substr($u->joined_on, 0, 7) <= $m)->count()]),
            'regions' => $count('region')->sortDesc()->map(fn ($v, $k) => ['label' => $k, 'value' => $v])->values(),
            'departments' => Department::orderBy('id')->get()->map(fn ($d) => $d->only(['name_sw', 'name_en']) + ['value' => $departments[$d->id] ?? 0])->push(['name_sw' => 'Bila idara', 'name_en' => 'No department', 'value' => $departments[''] ?? 0]),
            'centres' => Centre::orderBy('name')->get()->map(fn ($c) => ['label' => $c->name, 'value' => $centres[$c->id] ?? 0]),
            'journey' => collect([[0, 0], [1, 3], [4, 6], [7, 9], [10, 10]])->map(fn ($r) => ['from' => $r[0], 'to' => $r[1], 'value' => $active->whereBetween('weeks_completed', $r)->count()]),
        ];
    }

    private function activities(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->between(Activity::query(), 'starts_on', $from, $to)->where('month_only', false)->where('cancelled', false)->where('starts_on', '<=', now()->toDateString())
            ->withCount(['people as going' => fn ($q) => $q->where('activity_user.going', true), 'people as attended' => fn ($q) => $q->where('activity_user.attended', true)])->orderBy('starts_on')->get();
        $taken = $rows->where('attended', '>', 0);

        return [
            'held' => $rows->count(), 'recorded' => $taken->count(), 'average' => (int) round($taken->avg('attended') ?? 0), 'visits' => (int) $taken->sum('attended'),
            'sessions' => $taken->take(-24)->values()->map(fn ($a) => $a->only(['title_sw', 'title_en', 'starts_on', 'attended', 'going'])),
            'kinds' => $taken->groupBy('title_sw')->map(fn ($g) => ['name_sw' => $g[0]->title_sw, 'name_en' => $g[0]->title_en, 'sessions' => $g->count(), 'value' => (int) round($g->avg('attended'))])->sortByDesc('value')->values()->take(10),
        ];
    }

    private function community(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $in = fn ($q) => $q->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()]);
        $today = now()->toDateString();

        return [
            'testimonies' => $in(Testimony::where('status', 'approved'))->count(), 'public' => $in(Testimony::where('status', 'approved')->where('on_public_page', true)->where('public_consent', true))->count(),
            'categories' => $in(Testimony::where('status', 'approved'))->groupBy('category')->selectRaw('category, count(*) as total')->pluck('total', 'category'),
            'prayers' => $in(PrayerRequest::query())->count(), 'answered' => $in(PrayerRequest::where('answered', true))->count(),
            'classes' => StudyClass::where('is_open', true)->count(), 'tasks_open' => Task::whereNull('done_on')->count(), 'tasks_late' => Task::whereNull('done_on')->where('due_on', '<', $today)->count(),
            'tasks_done' => $this->between(Task::query(), 'done_on', $from, $to)->count(),
        ];
    }

    /** The same numbers as rows for Excel. */
    public function flat(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $r = $this->build($from, $to);
        $f = $r['finance'];
        $rows = [['Section', 'Item', 'Value', 'Detail'], ['Period', $r['from'], $r['to'], ''], ['Finance', 'Received TZS', $f['received'], ''], ['Finance', 'Spent TZS', $f['spent'], ''], ['Finance', 'Net TZS', (int) ($f['received'] - $f['spent']), ''], ['Finance', 'Contributions', $f['gifts'], ''], ['Finance', 'Members who gave', $f['givers'], ''], ['Finance', 'Pledged TZS', $f['pledged'], 'Paid '.$f['pledges_paid']]];
        foreach ($f['months'] as $m) { $rows[] = ['Month', $m['month'], $m['in'], 'Spent '.$m['out']]; }
        foreach ($f['funds'] as $x) { $rows[] = ['Fund', $x['name_sw'], $x['received'], 'Spent '.$x['spent'].', balance now '.$x['balance']]; }
        foreach ($f['projects'] as $x) { $rows[] = ['Project spending', $x['name_sw'], $x['spent'], 'All time '.$x['spent_all'].', budget '.$x['budget']]; }
        foreach ($f['departments'] as $x) { $rows[] = ['Department spending', $x['name_sw'], $x['spent'], 'Budget '.$f['budget_year'].': '.$x['budget']]; }
        foreach (['active', 'pending', 'joined', 'graduated'] as $k) { $rows[] = ['Members', ucfirst($k), $r['members'][$k], '']; }
        foreach ($r['members']['regions'] as $x) { $rows[] = ['Members by region', $x['label'] ?: '-', $x['value'], '']; }
        foreach ($r['members']['departments'] as $x) { $rows[] = ['Members by department', $x['name_sw'], $x['value'], '']; }
        foreach ($r['members']['centres'] as $x) { $rows[] = ['Members by centre', $x['label'], $x['value'], '']; }
        foreach ($r['activities']['sessions'] as $x) { $rows[] = ['Attendance', $x['starts_on'].' '.$x['title_sw'], $x['attended'], 'Said yes '.$x['going']]; }
        foreach (['testimonies', 'prayers', 'answered', 'classes', 'tasks_open', 'tasks_done'] as $k) { $rows[] = ['Community', ucfirst(str_replace('_', ' ', $k)), $r['community'][$k], '']; }

        return $rows;
    }
}
