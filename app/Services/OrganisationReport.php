<?php

namespace App\Services;

use App\Support\Choices;
use App\Models\Activity;
use App\Http\Controllers\PartnerPageController;
use App\Models\Asset;
use App\Models\BiblePlan;
use App\Models\Budget;
use App\Models\CallingAssessment;
use App\Models\Certificate;
use App\Models\Department;
use App\Models\DepartmentReport;
use App\Models\Expense;
use App\Models\FollowUp;
use App\Models\Leader;
use App\Models\MemberDetail;
use App\Models\PartnerApplication;
use App\Models\Pledge;
use App\Models\Project;
use App\Models\Resource;
use App\Models\StudyClass;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** All the figures of the KDTC quarterly, half-year or annual report. The words are kept in period_reports. */
class OrganisationReport
{
    public function __construct(private FinancialStatement $statement, private ReportBuilder $analytics, private Growth $growth, private SalvationReport $salvation, private Together $together) {}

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
            'leaders' => Leader::listed()->map(fn ($l) => collect($l)->only(['name', 'role_sw', 'role_en', 'is_head', 'team'])->all()),
            'profile' => $this->profile(),
            'classes' => $this->classes($a, $b),
            'tests' => [$this->together->tests($from, $to), $this->together->improved($from, $to)],
            'together' => $this->together->people($from, $to),
            'reach' => [$this->together->reach($from, $to)],
            'budget' => [$this->together->budget($to)],
            'certificates' => ['given' => Certificate::valid()->whereBetween('awarded_on', [$a, $b])->count(), 'all' => Certificate::valid()->where('awarded_on', '<=', $b)->count()],
            'activities' => $all['activities'] + ['special' => $this->special($from, $to), 'weekly' => $this->weekly($a, $b)],
            'community' => $all['community'],
            'bible' => $this->bible($a, $b),
            'library' => $this->library($from, $to),
            'calling' => CallingAssessment::whereBetween('completed_at', [$from->startOfDay(), $to->endOfDay()])->distinct()->count('user_id'),
            'care' => ['opened' => FollowUp::whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->count(), 'done' => FollowUp::whereBetween('done_on', [$a, $b])->count(),
                'saved' => MemberDetail::where('saved', 'yes')->whereBetween('saved_when', [substr($a, 0, 7), substr($b, 0, 7)])->count()],
            'salvation' => $this->salvation->build($from, $to),
            'partners' => $this->partners($from, $to),
            'departments' => $this->departments($a, $b),
            'department_reports' => DepartmentReport::where(['type' => $type, 'year' => $year, 'number' => $number])->whereNotNull('sent_at')->get()->map(fn ($d) => ['department_id' => $d->department_id, 'by' => $d->written_by] + $d->texts),
            'projects' => $this->projects($a, $b, $finance),
            'assets' => ['kinds' => Asset::count(), 'value' => (int) Asset::sum('value'), 'repair' => Asset::whereIn('condition', ['repair', 'broken'])->count()],
            'coming' => Activity::whereNull('weekly_session_id')->where('cancelled', false)->where('starts_on', '>', $b)
                ->where('starts_on', '<=', ($type === 'week' ? $to->addWeek() : $to->addDay()->addMonths(FinancialStatement::MONTHS[$type])->subDay())->toDateString())->orderBy('starts_on')->limit(20)->get()
                ->map(fn ($x) => $x->only(['title_sw', 'title_en', 'details_sw', 'details_en', 'starts_on', 'month_only'])),
        ];
    }

    /** Who the members are, in numbers. A question is left out until enough people have answered it, so nobody can be recognised. */
    private function profile(): array
    {
        $rows = MemberDetail::whereIn('user_id', User::active()->select('id'))->get(['gender', 'age_group', 'work']);

        return collect(['gender', 'age_group', 'work'])->mapWithKeys(function ($key) use ($rows) {
            $told = $rows->pluck($key)->filter();
            $counts = $told->countBy();

            return [$key => $told->count() < config('growth.smallest_group') ? [] : collect(config("about.$key.options"))->map(fn ($words, $k) => ['key' => $k, 'label_sw' => $words[0], 'label_en' => $words[1], 'value' => $counts[$k] ?? 0])->filter(fn ($r) => $r['value'])->values()->all()];
        })->all();
    }

    private function classes(string $from, string $to)
    {
        $until = min($to, now()->toDateString());
        $came = ClassProgress::marks()->groupBy('study_class_id')->selectRaw('study_class_id, count(*) as total')->pluck('total', 'study_class_id');

        return StudyClass::with(['teacher:id,name', 'centre:id,name'])->withCount(['students', 'graduates', 'students as completed' => fn ($q) => $q->whereNotNull('completed_on'), 'weeks as held' => fn ($q) => $q->where('held_on', '<=', $until)->where(fn ($q) => $q->whereNotNull('activated_at')->orWhereNotNull('ended_at'))])
            ->where('starts_on', '<=', $to)->where(fn ($q) => $q->where('is_open', true)->orWhere('starts_on', '>=', $from)->orWhereHas('weeks', fn ($q) => $q->whereBetween('held_on', [$from, $to])))->orderBy('starts_on')->get()
            ->map(fn ($c) => ['name' => $c->name, 'name_en' => $c->name_en, 'teacher' => $c->teacher?->name, 'centre' => $c->centre?->name, 'starts_on' => $c->starts_on, 'students' => $c->students_count, 'held' => $c->held, 'average' => $c->held ? (int) round(($came[$c->id] ?? 0) / $c->held) : 0, 'lessons' => $c->lessons, 'completed' => $c->isJourney() ? $c->completed : $c->graduates_count, 'is_open' => $c->is_open]);
    }

    private function bible(string $from, string $to): array
    {
        $read = fn () => DB::table('bible_reads')->whereBetween('read_on', [$from, $to]);

        return ['plans' => BiblePlan::where('first_on', '<=', $to)->count(), 'readers' => $read()->distinct()->count('user_id'), 'chapters' => $read()->count(), 'finished' => BiblePlan::whereBetween('finished_on', [$from, $to])->count()];
    }

    /** Teachings open to all members; class materials are not counted. */
    private function library(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $kinds = Resource::where('for_class', false)->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->groupBy('kind')->selectRaw('kind, count(*) as total')->pluck('total', 'kind');

        return ['added' => (int) $kinds->sum(), 'kinds' => (object) $kinds->all(), 'all' => Resource::where('for_class', false)->where('created_at', '<=', $to->endOfDay())->count()];
    }

    /** Churches and organisations: those working with KDTC, and what others asked for. Those still waiting are counted, not named. */
    private function partners(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $asked = PartnerApplication::whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->get(['purpose', 'topic', 'status', 'kind']);
        $count = fn ($rows) => ['asked' => $rows->count(), 'approved' => $rows->where('status', 'approved')->count(), 'waiting' => $rows->where('status', 'pending')->count()];
        [$training, $partner] = $asked->partition(fn ($p) => $p->isTraining());

        return [
            'list' => app(PartnerPageController::class)->rows(false)->filter(fn ($c) => ! $c['partner_since'] || $c['partner_since'] <= $to->toDateString())->values()
                ->map(fn ($c) => ['name' => $c['church'], 'kind' => $c['kind'], 'umbrella' => $c['umbrella'] === 'other' ? $c['umbrella_name'] : ($c['umbrella'] && $c['umbrella'] !== 'none' ? trim(explode(':', Choices::word('umbrellas', $c['umbrella'], 'en'))[0]) : null), 'place' => $c['place'] ?: $c['region'],
                    'since' => $c['partner_since'], 'new' => $c['partner_since'] >= $from->toDateString(), 'classes' => $c['classes'], 'trained' => $c['trained'], 'graduated' => $c['graduated']]),
            'requests' => $count($partner), 'training' => $count($training) + ['topics' => $training->countBy('topic')->map(fn ($n, $topic) => ['topic' => $topic, 'count' => $n])->values()],
        ];
    }

    /** Everything except the weekly sessions, one line each. */
    private function special(CarbonImmutable $from, CarbonImmutable $to)
    {
        return Activity::whereNull('weekly_session_id')->where('cancelled', false)->whereBetween('starts_on', [$from->toDateString(), $to->toDateString()])
            ->withCount(['people as attended' => fn ($q) => $q->where('activity_user.attended', true), 'people as going' => fn ($q) => $q->where('activity_user.going', true)])->with('studyClass:id,name')->orderBy('starts_on')->get()
            ->map(fn ($x) => $x->only(['id', 'title_sw', 'title_en', 'details_sw', 'details_en', 'starts_on', 'month_only', 'department_id', 'coordinator', 'going', 'attended']) + ['class' => $x->studyClass?->name]);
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

        $events = Activity::whereNull('weekly_session_id')->where('cancelled', false)->whereBetween('starts_on', [$from, min($to, now()->toDateString())])->groupBy('department_id')->selectRaw('department_id, count(*) as total')->pluck('total', 'department_id');

        return Department::orderBy('id')->get()->map(fn ($d) => $d->only(['id', 'name_sw', 'name_en']) + [
            'events' => (int) ($events[$d->id] ?? 0),
            'leader' => ($people[$d->id] ?? collect())->where('position', 'leader')->pluck('name')->join(', ') ?: null,
            'people' => ($people[$d->id] ?? collect())->count(), 'tasks' => (int) ($done[$d->id] ?? 0),
        ]);
    }

    /** What the system knows about one department, for its leader to write from. */
    public function department(Department $department, CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$a, $b] = [$from->toDateString(), $to->toDateString()];
        $team = User::active()->where('department_id', $department->id)->get(['id', 'joined_on']);
        $tasks = Task::where('department_id', $department->id)->get(['title', 'due_on', 'done_on']);
        $done = $tasks->filter(fn ($t) => $t->done_on && $t->done_on >= $a && $t->done_on <= $b);
        $spent = (int) Expense::where('department_id', $department->id)->where('status', 'paid')->whereBetween('paid_on', [$a, $b])->sum('amount');

        return [
            'people' => $team->count(), 'joined' => $team->filter(fn ($u) => $u->joined_on >= $a && $u->joined_on <= $b)->count(),
            'done' => $done->sortByDesc('done_on')->take(30)->pluck('title')->values(), 'done_count' => $done->count(), 'open' => $tasks->whereNull('done_on')->count(), 'late' => $tasks->filter(fn ($t) => ! $t->done_on && $t->due_on && $t->due_on < now()->toDateString())->count(),
            'events' => Activity::where('department_id', $department->id)->whereNull('weekly_session_id')->where('cancelled', false)->whereBetween('starts_on', [$a, min($b, now()->toDateString())])->withCount(['people as attended' => fn ($q) => $q->where('activity_user.attended', true)])->orderBy('starts_on')->get()->map(fn ($x) => $x->only(['title_sw', 'title_en', 'starts_on', 'month_only', 'attended'])),
            'served' => $this->together->served($department->id, $from, $to), 'spent' => $spent, 'budget' => (int) Budget::where('department_id', $department->id)->where('year', $from->year)->value('amount'),
        ];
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
