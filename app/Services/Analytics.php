<?php

namespace App\Services;

use App\Support\Operating;
use App\Http\Controllers\PartnerPageController;
use App\Models\Activity;
use App\Models\Budget;
use App\Models\Certificate;
use App\Models\Contribution;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\GrowthCheck;
use App\Models\MemberDetail;
use App\Models\PartnerApplication;
use App\Models\Pledge;
use App\Models\PrayerRequest;
use App\Models\Project;
use App\Models\StudyClass;
use App\Models\Task;
use App\Models\Testimony;
use App\Models\User;
use App\Models\WeeklySession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Advanced analytics, one section at a time. Every movement is given in steps (weeks for up to 100 days, otherwise months) for the chosen period
 * and for the same length of time just before it. "Engaged" = came to an activity, read the Bible or took a class lesson.
 * No giver is named and private words are never read.
 */
class Analytics
{
    public const SECTIONS = ['mine', 'team', 'overview', 'members', 'engagement', 'discipleship', 'finance', 'departments', 'partners', 'community', 'salvation', 'together'];

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    private CarbonImmutable $first;   // where the period before begins

    /** @var array<int, array{0: string, 1: string}> */
    private array $steps = [];

    /** @var array<int, array{0: string, 1: string}> */
    private array $stepsBefore = [];

    private ?Collection $engaged = null;

    public function __construct(private Growth $growth, private SalvationReport $salvation, private Together $together) {}

    /** The sections this person may open, in the order of the tabs. Whoever may read the KDTC report sees them all; other leaders see what they look after; a member sees only their own. */
    public static function open(User $me): array
    {
        $all = $me->seesReport();
        $may = [
            'overview' => $all, 'members' => $all || $me->may('members'), 'engagement' => $all || $me->takesAttendance() || $me->managesCare() || $me->may('members'),
            'discipleship' => $all || $me->managesClasses() || $me->may('bible'), 'finance' => $all, 'departments' => $all, 'partners' => $all,
            'community' => $all || $me->managesCare() || $me->may('testimonies') || $me->may('prayer'), 'salvation' => $all || $me->managesCare(), 'together' => $all || $me->managesCare(), 'team' => $me->may('department') && $me->department_id !== null, 'mine' => true,
        ];

        return array_keys(array_filter($may));
    }

    public function build(string $section, CarbonImmutable $from, CarbonImmutable $to, User $me): array
    {
        [$this->from, $this->to] = [$from, $to];
        [$this->steps, $this->stepsBefore, $this->engaged] = [[], [], null];
        $weekly = $from->diffInDays($to) <= 100;
        $count = 0;
        for ($d = $weekly ? $from : $from->startOfMonth(); $d <= $to; $d = $weekly ? $d->addDays(7) : $d->addMonthNoOverflow()) {
            $end = $weekly ? $d->addDays(6) : $d->endOfMonth();
            $this->steps[] = [max($d, $from)->toDateString(), min($end, $to)->toDateString()];
            $count++;
        }
        // By weeks, the time before has exactly as many days: one day is compared with the day before it, never with a whole week.
        $days = (int) $from->diffInDays($to) + 1;
        $this->first = $weekly ? $from->subDays($days) : $from->startOfMonth()->subMonthsNoOverflow($count);
        for ($i = 0; $i < $count; $i++) {
            $d = $this->first->addMonthsNoOverflow($i);
            $this->stepsBefore[] = $weekly ? array_map(fn ($x) => CarbonImmutable::parse($x)->subDays($days)->toDateString(), $this->steps[$i]) : [$d->toDateString(), $d->endOfMonth()->toDateString()];
        }

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'before' => [$this->first->toDateString(), $from->subDay()->toDateString()], 'unit' => $weekly ? 'week' : 'month', 'steps' => $this->steps, 'steps_before' => $this->stepsBefore] + $this->$section($me);
    }

    // ---------- Counting ----------

    /** Puts dated amounts into the steps. @param iterable<array{0: string, 1: int}> $rows */
    private function spread(iterable $rows): array
    {
        $out = ['now' => array_fill(0, count($this->steps), 0), 'before' => array_fill(0, count($this->steps), 0)];
        foreach ($rows as [$day, $n]) {
            foreach (['now' => $this->steps, 'before' => $this->stepsBefore] as $when => $steps) {
                foreach ($steps as $i => [$a, $b]) {
                    if ($day >= $a && $day <= $b) {
                        $out[$when][$i] += $n;
                        break 2;
                    }
                }
            }
        }

        return $out + ['total' => array_sum($out['now']), 'total_before' => array_sum($out['before'])];
    }

    /** Records by their day, counted or added up. */
    private function by($query, string $column, ?string $sum = null): array
    {
        return $this->spread($query->whereBetween($column, [$this->first->toDateString(), $this->to->toDateString().' 23:59:59'])->get([DB::raw("$column as day"), ...($sum ? [DB::raw("$sum as n")] : [])])->map(fn ($r) => [substr((string) $r->day, 0, 10), $sum ? (int) $r->n : 1]));
    }

    /** How many there are at the end of each step. */
    private function standing(Collection $days): array
    {
        $at = fn (string $end) => $days->filter(fn ($d) => $d && $d <= $end)->count();

        return ['now' => array_map(fn ($s) => $at($s[1]), $this->steps), 'before' => array_map(fn ($s) => $at($s[1]), $this->stepsBefore), 'total' => $at($this->to->toDateString()), 'total_before' => $at($this->from->subDay()->toDateString())];
    }

    /** Different people in each step. */
    private function people(Collection $rows): array
    {
        $in = fn (string $a, string $b) => $rows->filter(fn ($r) => $r->day >= $a && $r->day <= $b)->unique('user_id')->count();

        return ['now' => array_map(fn ($s) => $in(...$s), $this->steps), 'before' => array_map(fn ($s) => $in(...$s), $this->stepsBefore), 'total' => $in($this->from->toDateString(), $this->to->toDateString()), 'total_before' => $in($this->first->toDateString(), $this->from->subDay()->toDateString())];
    }

    /** Who took part on which day, from six months before the period or earlier. */
    private function engagedRows(): Collection
    {
        $since = min($this->first, $this->to->subMonths(6)->startOfMonth())->toDateString();

        return $this->engaged ??= self::took($since);
    }

    /** Each day a person came, read or learned, since a day. */
    public static function took(string $since): Collection
    {
        return DB::table('activity_user')->join('activities', 'activities.id', '=', 'activity_user.activity_id')->where('attended', true)->where('starts_on', '>=', $since)->get(['user_id', 'starts_on as day'])
            ->concat(DB::table('bible_reads')->where('read_on', '>=', $since)->distinct()->get(['user_id', 'read_on as day']))
            ->concat(DB::table('class_attendance')->where('created_at', '>=', $since)->get(['user_id', 'created_at as day'])->each(fn ($r) => $r->day = substr($r->day, 0, 10)))
            ->concat(DB::table('lesson_progress')->where('created_at', '>=', $since)->get(['user_id', 'created_at as day'])->each(fn ($r) => $r->day = substr($r->day, 0, 10)));
    }

    private function active(): Collection { return User::active()->get(['id', 'name', 'region', 'department_id', 'position', 'joined_on', 'weeks_completed', 'completed_on']); }

    private function attendance(): Collection
    {
        return Activity::where('cancelled', false)->where('month_only', false)->whereBetween('starts_on', [$this->first->toDateString(), min($this->to, now())->toDateString()])
            ->withCount(['people as attended' => fn ($q) => $q->where('activity_user.attended', true), 'people as going' => fn ($q) => $q->where('activity_user.going', true)])->orderBy('starts_on')->get();
    }

    private function balance(string $day): int
    {
        return (int) Contribution::where('status', 'confirmed')->where('paid_on', '<=', $day)->sum('amount') - (int) Expense::where('status', 'paid')->where('paid_on', '<=', $day)->sum('amount');
    }

    private function inPeriod(string $day): bool { return $day >= $this->from->toDateString() && $day <= $this->to->toDateString(); }

    // ---------- Sections ----------

    /** A member's own figures. The averages of KDTC beside them come from at least five people. */
    private function mine(User $me): array
    {
        $since = $this->first->toDateString();
        $visits = DB::table('activity_user')->join('activities', 'activities.id', '=', 'activity_user.activity_id')->where('attended', true)->where('cancelled', false)->where('starts_on', '>=', $since)->get(['user_id', 'starts_on as day', 'title_sw', 'title_en']);
        $reads = DB::table('bible_reads')->where('read_on', '>=', $since)->get(['user_id', 'read_on as day']);
        $gifts = $me->contributions()->with('fund:id,name_sw,name_en')->where('status', 'confirmed')->where('paid_on', '>=', $since)->get(['id', 'fund_id', 'amount', 'paid_on']);
        $count = fn (Collection $rows) => $this->spread($rows->where('user_id', $me->id)->map(fn ($r) => [$r->day, 1]));
        // What someone who takes part does on average in the same period.
        $usual = fn (Collection $rows) => ($g = $rows->filter(fn ($r) => $this->inPeriod($r->day))->groupBy('user_id'))->count() >= config('growth.smallest_group') ? round($g->avg(fn ($x) => $x->count()), 1) : null;
        $now = $gifts->filter(fn ($g) => $this->inPeriod($g->paid_on));
        $checks = GrowthCheck::where('user_id', $me->id)->orderBy('taken_on')->orderBy('id')->get();

        return [
            'visits' => $count($visits) + ['usual' => $usual($visits)], 'chapters' => $count($reads) + ['usual' => $usual($reads)], 'gifts' => $this->spread($gifts->map(fn ($g) => [$g->paid_on, $g->amount])),
            'read_all' => ['read' => DB::table('bible_reads')->where('user_id', $me->id)->count(), 'of' => config('bible.all')],
            'weeks' => ['done' => $me->weeks_completed, 'need' => Operating::get('graduate_weeks'), 'of' => StudyClass::WEEKS, 'graduated' => $me->completed_on],
            'attended' => $visits->where('user_id', $me->id)->filter(fn ($r) => $this->inPeriod($r->day))->groupBy('title_sw')->map(fn ($g) => ['title_sw' => $g[0]->title_sw, 'title_en' => $g[0]->title_en, 'times' => $g->count(), 'last' => $g->max('day')])->sortByDesc('times')->values(),
            'funds' => $now->groupBy('fund_id')->map(fn ($g) => ['id' => $g[0]->fund_id, 'name_sw' => $g[0]->fund->name_sw, 'name_en' => $g[0]->fund->name_en, 'value' => (int) $g->sum('amount'), 'count' => $g->count()])->sortByDesc('value')->values(),
            'journey' => collect($this->growth->steps(User::whereKey($me->id)->get())->first())->map(fn ($v, $k) => ['key' => $k, 'done' => $v])->values(),
            'growth' => $checks->take(-8)->values()->map(fn ($c) => ['day' => $c->taken_on, 'areas' => $c->areas()]),
            'areas' => collect(config('growth.areas'))->map(fn ($a, $k) => ['key' => $k, 'name_sw' => $a['sw'], 'name_en' => $a['en']])->values(),
        ];
    }

    /** The department of the person who leads it. */
    private function team(User $me): array
    {
        $department = $me->department;
        $team = $this->active()->where('department_id', $department->id);
        $ids = $team->pluck('id');
        $rows = $this->engagedRows()->whereIn('user_id', $ids);
        $came = DB::table('activity_user')->join('activities', 'activities.id', '=', 'activity_user.activity_id')->where('attended', true)->whereIn('user_id', $ids)->whereBetween('starts_on', [$this->from->toDateString(), $this->to->toDateString()])->groupBy('user_id')->selectRaw('user_id, count(*) as n, max(starts_on) as last')->get()->keyBy('user_id');
        $tasks = Task::where('department_id', $department->id)->get(['assigned_to', 'due_on', 'done_on']);

        return [
            'department' => $department->only(['id', 'name_sw', 'name_en']), 'engaged' => $this->people($rows) + ['of' => $team->count()],
            'done' => $this->by(Task::where('department_id', $department->id), 'done_on'), 'made' => $this->by(Task::where('department_id', $department->id), 'created_at'),
            'open' => $tasks->whereNull('done_on')->count(), 'late' => $tasks->filter(fn ($t) => ! $t->done_on && $t->due_on && $t->due_on < now()->toDateString())->count(),
            'spent' => $this->by(Expense::where('department_id', $department->id)->where('status', 'paid'), 'paid_on', 'amount'), 'year' => $this->to->year,
            'budget' => (int) Budget::where('department_id', $department->id)->where('year', $this->to->year)->value('amount'), 'spent_year' => (int) Expense::where('department_id', $department->id)->where('status', 'paid')->whereBetween('paid_on', [$this->to->startOfYear()->toDateString(), $this->to->toDateString()])->sum('amount'),
            'people' => $team->map(fn ($u) => ['name' => $u->name, 'position' => $u->position, 'times' => (int) ($came[$u->id]->n ?? 0), 'last' => $came[$u->id]->last ?? null, 'done' => $tasks->where('assigned_to', $u->id)->filter(fn ($t) => $t->done_on && $this->inPeriod($t->done_on))->count(), 'open' => $tasks->where('assigned_to', $u->id)->whereNull('done_on')->count()])->sortByDesc('times')->values(),
            'events' => $this->attendance()->filter(fn ($a) => $a->department_id === $department->id && ! $a->weekly_session_id && $this->inPeriod($a->starts_on))->map(fn ($a) => $a->only(['title_sw', 'title_en', 'starts_on', 'going', 'attended']))->values(),
        ];
    }

    private function overview(): array
    {
        $users = $this->active();
        $rows = $this->attendance();
        $income = $this->by(Contribution::where('status', 'confirmed'), 'paid_on', 'amount');
        $spent = $this->by(Expense::where('status', 'paid'), 'paid_on', 'amount');
        $engaged = $this->people($this->engagedRows()->whereIn('user_id', $users->pluck('id')));

        return [
            'cards' => [
                ['key' => 'members'] + $this->standing($users->pluck('joined_on')),
                ['key' => 'engaged', 'of' => $users->count()] + $engaged,
                ['key' => 'visits'] + $this->spread($rows->map(fn ($a) => [$a->starts_on, $a->attended])),
                ['key' => 'chapters'] + $this->by(DB::table('bible_reads'), 'read_on'),
                ['key' => 'graduates'] + $this->spread($users->pluck('completed_on')->filter()->map(fn ($d) => [substr($d, 0, 10), 1])),
                ['key' => 'testimonies'] + $this->by(Testimony::where('status', 'approved'), 'created_at'),
                ['key' => 'income', 'money' => true] + $income,
                ['key' => 'spent', 'money' => true] + $spent,
            ],
            'drifting' => $this->drifting($users)->count(), 'balance' => $this->balance($this->to->toDateString()),
        ];
    }

    private function members(): array
    {
        $users = $this->active();
        $details = MemberDetail::whereIn('user_id', $users->pluck('id'))->get();
        $answers = fn (string $key) => ['told' => ($told = $details->pluck($key)->filter())->count(), 'rows' => collect(config("about.$key.options"))->map(fn ($w, $k) => ['key' => $k, 'label_sw' => $w[0], 'label_en' => $w[1], 'value' => $told->filter(fn ($v) => $v === $k)->count()])->values()];
        $steps = $this->growth->steps($users);
        $since = $this->from->toDateString();

        return [
            'total' => $this->standing($users->pluck('joined_on')), 'joined' => $this->spread($users->pluck('joined_on')->filter()->map(fn ($d) => [$d, 1])),
            'waiting' => User::where('status', 'pending')->count(), 'suspended' => User::where('status', 'suspended')->count(), 'inactive' => User::where('status', 'inactive')->count(),
            'gender' => $answers('gender'), 'age' => $answers('age_group'), 'work' => $answers('work'), 'heard' => $answers('heard'),
            'regions' => $users->groupBy(fn ($u) => $u->region ?: '')->map(fn ($g, $r) => ['name' => $r, 'members' => $g->count(), 'joined' => $g->filter(fn ($u) => $u->joined_on && $this->inPeriod($u->joined_on))->count(), 'graduated' => $g->whereNotNull('completed_on')->count()])->sortByDesc('members')->values(),
            'journey' => collect(Growth::STEPS)->map(fn ($s) => ['key' => $s, 'value' => $steps->where($s, true)->count()]),
            'cohorts' => $this->cohorts($users),
        ];
    }

    /** Of the people who joined in one month, how many took part in each month after it. */
    private function cohorts(Collection $users): array
    {
        $seen = $this->engagedRows()->map(fn ($r) => $r->user_id.'|'.substr($r->day, 0, 7))->flip();
        $out = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = $this->to->startOfMonth()->subMonthsNoOverflow($i);
            $group = $users->filter(fn ($u) => substr((string) $u->joined_on, 0, 7) === $month->format('Y-m'));
            if ($group->isEmpty()) {
                continue;
            }
            $row = [];
            for ($k = 0; $k <= $i; $k++) {
                $m = $month->addMonthsNoOverflow($k)->format('Y-m');
                $row[] = (int) round($group->filter(fn ($u) => isset($seen["{$u->id}|$m"]))->count() / $group->count() * 100);
            }
            $out[] = ['month' => $month->format('Y-m'), 'size' => $group->count(), 'kept' => $row];
        }

        return $out;
    }

    /** Took part 30 to 90 days before the end of the period, and not since. */
    private function drifting(Collection $users): Collection
    {
        $rows = $this->engagedRows()->filter(fn ($r) => $r->day <= $this->to->toDateString())->groupBy('user_id');
        [$recent, $old] = [$this->to->subDays(30)->toDateString(), $this->to->subDays(90)->toDateString()];

        return $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'last' => isset($rows[$u->id]) ? $rows[$u->id]->max('day') : null])->filter(fn ($p) => $p['last'] && $p['last'] < $recent && $p['last'] >= $old)->sortBy('last')->values();
    }

    /** The same people as in the figure, on another day; used by App\Services\Sources. */
    public function driftingAt(CarbonImmutable $to): Collection
    {
        [$this->from, $this->to, $this->first, $this->engaged] = [$to, $to, $to, null];

        return $this->drifting($this->active());
    }

    private function engagement(User $me): array
    {
        $users = $this->active();
        $all = $this->attendance();
        $now = $all->filter(fn ($a) => $this->inPeriod($a->starts_on));
        $sessions = WeeklySession::whereIn('id', $all->pluck('weekly_session_id')->filter()->unique())->orderBy('id')->get(['id', 'title_sw', 'title_en']);
        $average = fn (Collection $rows) => ($r = $rows->where('attended', '>', 0))->isEmpty() ? null : (int) round($r->avg('attended'));
        $times = DB::table('activity_user')->where('attended', true)->whereIn('activity_id', $now->pluck('id'))->groupBy('user_id')->selectRaw('user_id, count(*) as n')->pluck('n', 'user_id');
        $drifting = $this->drifting($users);

        return [
            'engaged' => $this->people($this->engagedRows()->whereIn('user_id', $users->pluck('id'))) + ['of' => $users->count()],
            'visits' => $this->spread($all->map(fn ($a) => [$a->starts_on, $a->attended])),
            // One line for each weekly session: the average of each step.
            'sessions' => $sessions->map(fn ($s) => $s->only(['id', 'title_sw', 'title_en']) + ['now' => array_map(fn ($st) => $average($all->where('weekly_session_id', $s->id)->whereBetween('starts_on', $st)), $this->steps)]),
            'table' => $now->where('starts_on', '<=', now()->toDateString())->groupBy(fn ($a) => $a->weekly_session_id ? "w{$a->weekly_session_id}" : "a{$a->id}")->map(fn ($g) => $g[0]->only(['title_sw', 'title_en', 'weekly_session_id', 'id']) + ['held' => $g->count(), 'recorded' => $g->where('attended', '>', 0)->count(), 'average' => $average($g), 'best' => $g->max('attended'), 'promised' => (int) $g->sum('going'),
                'before' => $g[0]->weekly_session_id ? $average($all->where('weekly_session_id', $g[0]->weekly_session_id)->where('starts_on', '<', $this->from->toDateString())) : null])->sortByDesc('average')->values(),
            'often' => collect([[0, 0], [1, 2], [3, 5], [6, 10], [11, null]])->map(fn ($r) => ['from' => $r[0], 'to' => $r[1], 'value' => $users->filter(fn ($u) => ($times[$u->id] ?? 0) >= $r[0] && ($r[1] === null || ($times[$u->id] ?? 0) <= $r[1]))->count()]),
            'drifting' => ['count' => $drifting->count(), 'people' => $me->isAdmin() || $me->managesCare() ? $drifting->take(30) : null],
        ];
    }

    private function discipleship(): array
    {
        $users = $this->active();
        $ids = $users->pluck('id');
        $took = ClassProgress::marks()->groupBy('study_class_id', 'week')->selectRaw('study_class_id, week, count(*) as n')->get()->groupBy('study_class_id');
        $reads = DB::table('bible_reads')->where('read_on', '>=', $this->first->toDateString())->get(['user_id', 'read_on as day']);
        $growth = $this->growth->overview($this->to);

        return [
            'tests' => [$this->together->tests($this->from, $this->to), $this->together->improved($this->from, $this->to)],
            'lessons' => $this->by(DB::table('lesson_progress'), 'created_at'), 'graduates' => $this->spread($users->pluck('completed_on')->filter()->map(fn ($d) => [substr($d, 0, 10), 1])),
            'certificates' => $this->by(Certificate::valid(), 'awarded_on'), 'readers' => $this->people($reads), 'chapters' => $this->spread($reads->countBy('day')->map(fn ($n, $d) => [$d, $n])->values()),
            // How far the members have come: a person at week 6 also passed weeks 1 to 5.
            'weeks' => collect(range(1, StudyClass::WEEKS))->map(fn ($w) => ['week' => $w, 'value' => $users->where('weeks_completed', '>=', $w)->count()]),
            'classes' => StudyClass::with(['teacher:id,name', 'weeks:id,study_class_id,week,held_on'])->withCount(['students', 'graduates', 'students as graduated' => fn ($q) => $q->whereNotNull('completed_on')])->where('starts_on', '<=', $this->to->toDateString())->latest('starts_on')->limit(12)->get()->sortBy('starts_on')->values()
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'name_en' => $c->name_en, 'teacher' => $c->teacher?->name, 'starts_on' => $c->starts_on, 'students' => $c->students_count, 'graduated' => $c->isJourney() ? $c->graduated : $c->graduates_count,
                    'weeks' => $c->weeks->map(fn ($w) => $w->held_on > now()->toDateString() ? null : (int) (($took[$c->id] ?? collect())->firstWhere('week', $w->week)->n ?? 0))]),
            'growth' => collect(config('growth.areas'))->map(fn ($a, $k) => ['name_sw' => $a['sw'], 'name_en' => $a['en'], 'first' => $growth['first'][$k] ?? null, 'now' => ($growth['last'] ?? $growth['now'])[$k] ?? null])->values(),
            'growth_people' => ['took' => $growth['took_part'], 'compared' => $growth['compared'], 'least' => $growth['least'], 'of' => $ids->count()],
        ];
    }

    private function finance(): array
    {
        $gifts = Contribution::where('status', 'confirmed')->whereBetween('paid_on', [$this->first->toDateString(), $this->to->toDateString()])->get(['user_id', 'fund_id', 'amount', 'method', 'paid_on']);
        $bills = Expense::where('status', 'paid')->whereBetween('paid_on', [$this->first->toDateString(), $this->to->toDateString()])->get(['project_id', 'department_id', 'fund_id', 'amount', 'paid_on']);
        [$in, $out] = [$gifts->filter(fn ($g) => $this->inPeriod($g->paid_on)), $bills->filter(fn ($g) => $this->inPeriod($g->paid_on))];
        [$wasIn, $wasOut] = [$gifts->filter(fn ($g) => ! $this->inPeriod($g->paid_on)), $bills->filter(fn ($g) => ! $this->inPeriod($g->paid_on))];
        $known = $in->whereNotNull('user_id')->groupBy('user_id')->map(fn ($g) => $g->sum('amount'))->sortDesc()->values();
        $months = max(1, $this->from->diffInDays($this->to) / 30.44);
        $balance = $this->balance($this->to->toDateString());
        $pledges = Pledge::where('cancelled', false)->get();

        return [
            'income' => $this->spread($gifts->map(fn ($g) => [$g->paid_on, $g->amount])), 'spent' => $this->spread($bills->map(fn ($g) => [$g->paid_on, $g->amount])),
            'balance' => ['now' => array_map(fn ($s) => $this->balance($s[1]), $this->steps), 'total' => $balance, 'total_before' => $this->balance($this->from->subDay()->toDateString())],
            'givers' => $this->people($gifts->whereNotNull('user_id')->map(fn ($g) => (object) ['user_id' => $g->user_id, 'day' => $g->paid_on])),
            'gift' => ['average' => (int) round($in->avg('amount') ?? 0), 'average_before' => (int) round($wasIn->avg('amount') ?? 0), 'middle' => (int) ($in->median('amount') ?? 0), 'count' => $in->count()],
            // How much depends on a few people. Shown only when at least five gave, so nobody's gifts can be worked out.
            'top_share' => $known->count() >= 5 && $known->sum() ? (int) round($known->take((int) ceil($known->count() / 5))->sum() / $known->sum() * 100) : null,
            'runway' => $out->sum('amount') > 0 && $balance > 0 ? round($balance / ($out->sum('amount') / $months), 1) : null,
            'funds' => Fund::orderBy('id')->get()->map(fn ($f) => $f->only(['id', 'name_sw', 'name_en', 'goal']) + ['in' => (int) $in->where('fund_id', $f->id)->sum('amount'), 'before' => (int) $wasIn->where('fund_id', $f->id)->sum('amount'), 'out' => (int) $out->where('fund_id', $f->id)->sum('amount'), 'balance' => $f->balance()])->filter(fn ($f) => $f['in'] || $f['before'] || $f['out'] || $f['balance'])->values(),
            'methods' => $in->groupBy('method')->map(fn ($g, $m) => ['label' => $m, 'value' => (int) $g->sum('amount'), 'count' => $g->count()])->sortByDesc('value')->values(),
            'projects' => Project::orderBy('id')->get()->map(fn ($p) => $p->only(['id', 'name_sw', 'name_en', 'budget']) + ['spent' => (int) $out->where('project_id', $p->id)->sum('amount'), 'before' => (int) $wasOut->where('project_id', $p->id)->sum('amount'), 'all' => (int) $p->expenses()->where('status', 'paid')->sum('amount')])->filter(fn ($p) => $p['spent'] || $p['before'] || $p['budget'])->values(),
            'pledges' => ['count' => $pledges->count(), 'amount' => (int) $pledges->sum('amount'), 'paid' => (int) $pledges->sum(fn ($p) => $p->paid())],
        ];
    }

    private function departments(): array
    {
        $users = $this->active()->groupBy('department_id');
        $rows = $this->attendance()->filter(fn ($a) => $this->inPeriod($a->starts_on));
        $budget = Budget::where('year', $this->to->year)->pluck('amount', 'department_id');
        $year = Expense::where('status', 'paid')->whereBetween('paid_on', [$this->to->startOfYear()->toDateString(), $this->to->toDateString()])->groupBy('department_id')->selectRaw('department_id, sum(amount) as n')->pluck('n', 'department_id');
        $tasks = Task::get(['department_id', 'due_on', 'done_on', 'created_at']);
        $came = $this->engagedRows()->filter(fn ($r) => $this->inPeriod($r->day))->pluck('user_id')->flip();

        return [
            'year' => $this->to->year, 'done' => $this->by(Task::query(), 'done_on'), 'made' => $this->by(Task::query(), 'created_at'),
            'rows' => Department::orderBy('id')->get()->map(function ($d) use ($users, $rows, $budget, $year, $tasks, $came) {
                $team = $users[$d->id] ?? collect();
                $mine = $tasks->where('department_id', $d->id);
                $done = $mine->filter(fn ($t) => $t->done_on && $this->inPeriod($t->done_on));

                return $d->only(['id', 'name_sw', 'name_en']) + ['people' => $team->count(), 'engaged' => $team->filter(fn ($u) => isset($came[$u->id]))->count(), 'events' => $rows->where('department_id', $d->id)->whereNull('weekly_session_id')->count(),
                    'done' => $done->count(), 'on_time' => $done->filter(fn ($t) => ! $t->due_on || $t->done_on <= $t->due_on)->count(), 'open' => $mine->whereNull('done_on')->count(), 'late' => $mine->filter(fn ($t) => ! $t->done_on && $t->due_on && $t->due_on < now()->toDateString())->count(),
                    'budget' => (int) ($budget[$d->id] ?? 0), 'spent' => (int) ($year[$d->id] ?? 0)];
            }),
        ];
    }

    private function partners(): array
    {
        $rows = app(PartnerPageController::class)->rows(false);
        $asked = PartnerApplication::whereBetween('created_at', [$this->from->startOfDay(), $this->to->endOfDay()])->get();

        return [
            'total' => $this->standing($rows->pluck('partner_since')), 'requests' => $this->by(PartnerApplication::where('purpose', '!=', 'training'), 'created_at'), 'training' => $this->by(PartnerApplication::where('purpose', 'training'), 'created_at'),
            'rows' => $rows->map(fn ($c) => ['name' => $c['church'], 'kind' => $c['kind'], 'place' => $c['place'] ?: $c['region'], 'members' => $c['church_members'], 'classes' => $c['classes'], 'trained' => $c['trained'], 'graduated' => $c['graduated']])->sortByDesc('trained')->values(),
            'status' => ['approved' => $asked->where('status', 'approved')->count(), 'pending' => $asked->where('status', 'pending')->count(), 'declined' => $asked->where('status', 'declined')->count()],
            'answer_days' => ($d = $asked->whereNotNull('decided_at'))->isEmpty() ? null : round($d->avg(fn ($p) => $p->created_at->diffInHours($p->decided_at) / 24), 1),
            'umbrellas' => $asked->countBy(fn ($p) => $p->umbrella ?? 'none')->map(fn ($n, $k) => ['key' => $k, 'value' => $n])->values(), 'topics' => $asked->whereNotNull('topic')->countBy('topic')->sortDesc()->map(fn ($n, $k) => ['label' => $k, 'value' => $n])->values(),
        ];
    }

    private function community(): array
    {
        $said = Testimony::where('status', 'approved')->whereBetween('created_at', [$this->from->startOfDay(), $this->to->endOfDay()])->get(['category']);
        $asked = PrayerRequest::whereBetween('created_at', [$this->from->startOfDay(), $this->to->endOfDay()])->get(['answered']);
        $care = DB::table('follow_ups')->whereBetween('created_at', [$this->from->startOfDay(), $this->to->endOfDay()])->get(['reason', 'created_at', 'done_on']);
        $done = $care->whereNotNull('done_on');

        return [
            'reach' => [$this->together->reach($this->from, $this->to)],
            'testimonies' => $this->by(Testimony::where('status', 'approved'), 'created_at'), 'prayers' => $this->by(PrayerRequest::query(), 'created_at'), 'care' => $this->by(DB::table('follow_ups'), 'created_at'),
            'categories' => $said->countBy('category')->map(fn ($n, $k) => ['key' => $k, 'value' => $n])->sortByDesc('value')->values(), 'answered' => $asked->where('answered', true)->count(),
            'reasons' => $care->groupBy('reason')->map(fn ($g, $k) => ['key' => $k, 'opened' => $g->count(), 'done' => $g->whereNotNull('done_on')->count()])->sortByDesc('opened')->values(),
            'care_days' => $done->isEmpty() ? null : round($done->avg(fn ($c) => max(0, CarbonImmutable::parse(substr($c->created_at, 0, 10))->diffInDays($c->done_on))), 1), 'care_done' => $done->count(),
            'library' => DB::table('resources')->where('for_class', false)->whereNull('suspended_at')->groupBy('kind')->selectRaw('kind, count(*) as n')->pluck('n', 'kind')->map(fn ($n, $k) => ['key' => $k, 'value' => (int) $n])->values(),
        ];
    }

    /** One-to-one discipleship, home groups and the serving roster. */
    private function together(): array
    {
        $weeks = DB::table('home_group_meetings')->where('held', true)->whereBetween('met_on', [$this->first->toDateString(), $this->to->toDateString()])->get(['id', 'met_on', 'visitors']);
        $came = DB::table('home_group_attendance')->whereIn('home_group_meeting_id', $weeks->pluck('id'))->groupBy('home_group_meeting_id')->selectRaw('home_group_meeting_id as id, count(*) as n')->pluck('n', 'id');

        return [
            'blocks' => $this->together->people($this->from, $this->to), 'met' => $this->by(DB::table('mentor_meetings'), 'met_on'),
            'came' => $this->spread($weeks->map(fn ($w) => [substr($w->met_on, 0, 10), (int) ($came[$w->id] ?? 0) + $w->visitors])),
            'served' => $this->by(DB::table('duties')->join('activities', 'activities.id', '=', 'activity_id')->where('cancelled', false)->where(fn ($q) => $q->whereNull('answer')->orWhere('answer', 'yes')), 'starts_on'),
        ];
    }

    /** From the short journey and the answer about salvation, to what member care reported. */
    private function salvation(): array
    {
        $care = fn () => DB::table('follow_ups')->where('reason', 'salvation');
        $asked = $care()->leftJoin('users', 'users.id', '=', 'follow_ups.user_id')->leftJoin('member_details', 'member_details.user_id', '=', 'follow_ups.user_id')
            ->whereBetween('follow_ups.created_at', [$this->from->startOfDay(), $this->to->endOfDay()])->get(['follow_ups.user_id', 'follow_ups.guest_region', 'users.region', 'member_details.gender', 'member_details.age_group', 'follow_ups.result']);
        // Too few answers could point to one person, so they are left out.
        $share = fn (string $key) => ($told = $asked->pluck($key)->filter())->count() < config('growth.smallest_group') ? [] : collect(config("about.$key.options"))->map(fn ($w, $k) => ['label_sw' => $w[0], 'label_en' => $w[1], 'value' => $told->filter(fn ($x) => $x === $k)->count()])->filter(fn ($r) => $r['value'])->values()->all();

        return [
            'sum' => $this->salvation->build($this->from, $this->to), 'journey' => ['saved' => $this->by(DB::table('journey_ends')->where('was_saved', true), 'ended_on'), 'others' => $this->by(DB::table('journey_ends')->where('was_saved', false), 'ended_on')],
            'asked' => $this->by($care(), 'created_at'), 'closed' => $this->by($care(), 'done_on'), 'received' => $this->by($care()->where('result', 'saved'), 'done_on'),
            'regions' => $asked->groupBy(fn ($r) => ($r->user_id ? $r->region : $r->guest_region) ?: '')->map(fn ($g, $k) => ['name' => $k, 'asked' => $g->count(), 'received' => $g->where('result', 'saved')->count()])->sortByDesc('asked')->values(),
            'gender' => $share('gender'), 'age_group' => $share('age_group'),
        ];
    }
}
