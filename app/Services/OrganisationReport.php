<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\Department;
use App\Models\Pledge;
use App\Models\Project;
use App\Models\StudyClass;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;

/** All the figures of the KDTC quarterly, half-year or annual report. The words are kept in period_reports. */
class OrganisationReport
{
    public function __construct(private FinancialStatement $statement, private ReportBuilder $analytics, private Growth $growth) {}

    public function build(string $type, int $year, int $number): array
    {
        [$from, $to] = $this->statement->period($type, $year, $number);
        $finance = $this->statement->build($type, $year, $number);
        $all = $this->analytics->build($from, $to);
        [$a, $b] = [$from->toDateString(), $to->toDateString()];
        $pledges = Pledge::where('cancelled', false)->get();

        return [
            'from' => $a, 'to' => $b, 'finished' => $finance['finished'], 'made_on' => now()->toDateString(),
            'finance' => $finance,
            'pledges' => ['count' => $pledges->count(), 'amount' => (int) $pledges->sum('amount'), 'paid' => (int) $pledges->sum(fn ($p) => $p->paid())],
            'members' => $all['members'],
            'growth' => $this->growth->overview($to),
            'classes' => StudyClass::with('teacher:id,name')->withCount(['students', 'students as completed' => fn ($q) => $q->where('weeks_completed', '>=', 10)])
                ->where('starts_on', '<=', $b)->where(fn ($q) => $q->where('is_open', true)->orWhere('starts_on', '>=', $a))->orderBy('starts_on')->get()
                ->map(fn ($c) => ['name' => $c->name, 'teacher' => $c->teacher?->name, 'starts_on' => $c->starts_on, 'students' => $c->students_count, 'completed' => $c->completed, 'is_open' => $c->is_open]),
            'activities' => $all['activities'] + ['special' => $this->special($from, $to), 'weekly' => $this->weekly($a, $b)],
            'community' => $all['community'],
            'departments' => $this->departments($a, $b),
            'projects' => $this->projects($a, $b, $finance),
            'assets' => ['kinds' => Asset::count(), 'value' => (int) Asset::sum('value'), 'repair' => Asset::whereIn('condition', ['repair', 'broken'])->count()],
            'coming' => Activity::whereNull('weekly_session_id')->where('cancelled', false)->where('starts_on', '>', $b)
                ->where('starts_on', '<=', $to->addMonths(FinancialStatement::MONTHS[$type])->endOfMonth()->toDateString())->orderBy('starts_on')->limit(20)->get()
                ->map(fn ($x) => $x->only(['title_sw', 'title_en', 'details_sw', 'details_en', 'starts_on', 'month_only'])),
        ];
    }

    /** Everything except the weekly sessions, one line each. */
    private function special(CarbonImmutable $from, CarbonImmutable $to)
    {
        return Activity::whereNull('weekly_session_id')->where('cancelled', false)->whereBetween('starts_on', [$from->toDateString(), $to->toDateString()])
            ->withCount(['people as attended' => fn ($q) => $q->where('activity_user.attended', true)])->orderBy('starts_on')->get()
            ->map(fn ($x) => $x->only(['id', 'title_sw', 'title_en', 'details_sw', 'details_en', 'starts_on', 'month_only', 'department_id', 'attended']));
    }

    private function weekly(string $from, string $to)
    {
        return Activity::whereNotNull('weekly_session_id')->where('cancelled', false)->whereBetween('starts_on', [$from, min($to, now()->toDateString())])
            ->withCount(['people as attended' => fn ($q) => $q->where('activity_user.attended', true)])->get()->groupBy('weekly_session_id')
            ->map(fn ($g) => $g[0]->only(['title_sw', 'title_en']) + ['sessions' => $g->count(), 'recorded' => $g->where('attended', '>', 0)->count(), 'average' => (int) round($g->where('attended', '>', 0)->avg('attended') ?? 0)])->values();
    }

    private function departments(string $from, string $to)
    {
        $people = User::active()->whereNotNull('department_id')->get(['name', 'department_id', 'position'])->groupBy('department_id');
        $done = Task::whereBetween('done_on', [$from, $to])->groupBy('department_id')->selectRaw('department_id, count(*) as total')->pluck('total', 'department_id');

        return Department::orderBy('id')->get()->map(fn ($d) => $d->only(['id', 'name_sw', 'name_en']) + [
            'leader' => ($people[$d->id] ?? collect())->where('position', 'leader')->pluck('name')->join(', ') ?: null,
            'people' => ($people[$d->id] ?? collect())->count(), 'tasks' => (int) ($done[$d->id] ?? 0),
        ]);
    }

    private function projects(string $from, string $to, array $finance)
    {
        $spent = collect($finance['projects'])->whereNotNull('id')->pluck('out', 'id');

        return Project::orderBy('id')->get()->filter(fn ($p) => ($p->is_open && (! $p->starts_on || $p->starts_on <= $to)) || ($spent[$p->id] ?? 0) || ($p->ends_on >= $from && $p->ends_on <= $to))->values()
            ->map(fn ($p) => $p->only(['id', 'name_sw', 'name_en', 'nature', 'budget', 'starts_on', 'ends_on', 'is_open']) + [
                'spent' => $spent[$p->id] ?? 0, 'spent_all' => (int) $p->expenses()->where('status', 'paid')->where('paid_on', '<=', $to)->sum('amount'),
            ]);
    }
}
