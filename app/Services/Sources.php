<?php

namespace App\Services;

use App\Http\Controllers\PartnerPageController;
use App\Models\Activity;
use App\Models\Certificate;
use App\Models\Contribution;
use App\Models\Expense;
use App\Models\FollowUp;
use App\Models\MemberDetail;
use App\Models\PartnerApplication;
use App\Models\Pledge;
use App\Models\PrayerRequest;
use App\Models\Resource;
use App\Models\Task;
use App\Models\Testimony;
use App\Models\User;
use App\Support\Choices;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The records behind a figure: what opens when someone presses a card, a bar or a point of a chart. "figure" is the same number, counted from these records;
 * when a figure of App\Services\Analytics changes, its source here changes with it. Names, givers and phone numbers follow the permissions of the person who looks.
 */
class Sources
{
    /** kind => [sections of the analytics it belongs to, who sees the names, the page where the records are kept]. */
    private const KINDS = [
        'members' => ['overview,members', 'members', 'members'], 'joined' => ['members', 'members', 'members'], 'status' => ['members', 'members', 'members'], 'group' => ['members', 'members', 'members'], 'step' => ['members', 'members', 'members'], 'cohort' => ['members', 'members', 'members'],
        'graduates' => ['overview,discipleship,members', 'classes', 'certificates'], 'week' => ['discipleship', 'classes', 'classes'], 'lessons' => ['discipleship', 'classes', 'classes'], 'lesson' => ['discipleship', 'classes', 'classes'], 'certificates' => ['discipleship', 'classes', 'certificates'],
        'engaged' => ['overview,engagement,departments,team', 'part', 'attendance'], 'drifting' => ['overview,engagement', 'care', 'care'], 'often' => ['engagement', 'part', 'attendance'], 'visits' => ['overview,engagement', 'all', 'attendance'], 'came' => ['overview,engagement,departments,team', 'part', 'attendance'],
        'chapters' => ['overview,discipleship', 'bible', 'bible-report'], 'readers' => ['discipleship', 'bible', 'bible-report'],
        'income' => ['overview,finance', 'money', 'finance'], 'waiting' => ['finance', 'money', 'finance'], 'givers' => ['finance', 'money', 'finance'], 'pledges' => ['finance', 'money', 'finance'], 'balance' => ['overview,finance', 'money', 'statement'],
        'spent' => ['overview,finance,departments,team', 'all', 'expenses'], 'unpaid' => ['finance', 'all', 'expenses'],
        'tasks' => ['departments,team', 'all', 'tasks'], 'events' => ['departments,team', 'all', 'activities'], 'team' => ['departments,team', 'all', 'departments'],
        'partners' => ['partners', 'all', 'partners'], 'requests' => ['partners', 'all', 'partners'],
        'testimonies' => ['overview,community', 'all', 'testimonies'], 'prayers' => ['community', 'all', 'prayer'], 'care' => ['community', 'care', 'care'], 'library' => ['community', 'all', 'library'],
        'saving' => ['salvation', 'care', 'care'], 'standing' => ['salvation', 'care', 'members'], 'savedin' => ['salvation', 'care', 'members'], 'journeys' => ['salvation', 'care', 'care'],
        'mentoring' => ['together', 'care', 'mentors'], 'mentormeetings' => ['together', 'care', 'mentors'], 'grouped' => ['together', 'care', 'home-groups'], 'groupweeks' => ['together', 'all', 'home-groups'], 'duties' => ['together', 'all', 'roster'], 'tested' => ['discipleship', 'classes', 'classes'],
        'my_visits' => ['mine', 'all', 'activities'], 'my_chapters' => ['mine', 'all', 'bible'], 'my_gifts' => ['mine', 'all', 'my-contributions'],
    ];

    /** A leader who only opens the page of their own department sees these, for that department alone. */
    private const OF_TEAM = ['engaged', 'came', 'spent', 'tasks', 'events', 'team'];

    private const MOST = 300;

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    private string $a;

    private string $b;

    /** @var array<string, string> */
    private array $by = [];

    private bool $names = true;

    public function __construct(private Analytics $analytics, private Growth $growth) {}

    /** @return array<int, string> what this person may open; the pages use it to know which figures can be pressed. */
    public static function open(User $me): array
    {
        $sections = Analytics::open($me);

        return array_keys(array_filter(self::KINDS, fn ($k) => array_intersect(explode(',', $k[0]), $sections)));
    }

    /** @param array<string, string> $by what narrows it, such as ['fund' => '3'] */
    public function build(string $kind, array $by, CarbonImmutable $from, CarbonImmutable $to, User $me): array
    {
        abort_unless(in_array($kind, self::open($me), true), 403);
        [$sections, $gate, $page] = self::KINDS[$kind];
        $open = array_intersect(explode(',', $sections), Analytics::open($me));
        if (in_array($kind, self::OF_TEAM, true) && array_values($open) === ['team']) {
            $mine = $kind === 'came' ? Activity::whereKey((int) ($by['activity'] ?? 0))->value('department_id') : ($by['department'] ?? null);
            abort_unless((int) $mine === $me->department_id, 403);
        }
        [$this->from, $this->to, $this->a, $this->b, $this->by] = [$from, $to, $from->toDateString(), $to->toDateString(), $by];
        // The team of one's own department is named on the page itself.
        $this->names = in_array('team', $open, true) && in_array($kind, self::OF_TEAM, true) && (int) ($by['department'] ?? 0) === $me->department_id ? true : match ($gate) {
            'members' => $me->may('members'), 'part' => $me->may('members') || $me->takesAttendance() || $me->managesCare(), 'classes' => $me->managesClasses() || $me->may('members'),
            'bible' => $me->may('bible'), 'money' => $me->seesFinance(), 'care' => $me->managesCare(), default => true,
        };
        [$figure, $unit, $rows] = str_starts_with($kind, 'my_') ? $this->$kind($me) : $this->$kind();
        $rows = collect($rows)->values();

        // Without the right to see names, only how many there are. The words of a prayer are never shown to anyone here.
        return ['figure' => $figure, 'unit' => $unit, 'count' => $rows->count(), 'page' => $page, 'hidden' => ! $this->names && $unit !== 'money', 'rows' => ! $this->names && $unit !== 'money' ? [] : $rows->take(self::MOST)];
    }

    // ---------- Helpers ----------

    private function sw(): bool { return app()->isLocale('sw'); }

    private function w(object $x, string $field = 'name'): string { return (string) ($this->sw() ? $x->{"{$field}_sw"} : ($x->{"{$field}_en"} ?: $x->{"{$field}_sw"})); }

    private function row(?string $title, array $sub = [], ?string $day = null, ?int $value = null, array $more = []): array
    {
        return ['title' => $title ?: '–', 'sub' => implode(' · ', array_filter($sub)), 'day' => $day ? substr($day, 0, 10) : null, 'value' => $value] + $more;
    }

    private function active(): Collection { return User::active()->with('department')->orderBy('name')->get(); }

    private function person(User $u, ?string $day = null, ?int $value = null): array { return $this->row($u->name, [$u->region, $u->department ? $this->w($u->department) : null], $day, $value, ['member' => $u->id]); }

    private function days($query, string $column) { return $query->whereBetween($column, [$this->a, $this->b.' 23:59:59']); }

    private function count(Collection $rows): array { return [$rows->count(), 'count', $rows]; }

    // ---------- People ----------

    private function members(): array { return $this->count($this->active()->filter(fn ($u) => $u->joined_on && $u->joined_on <= $this->b)->map(fn ($u) => $this->person($u, $u->joined_on))); }

    private function joined(): array
    {
        $rows = $this->active()->filter(fn ($u) => $u->joined_on && $u->joined_on >= $this->a && $u->joined_on <= $this->b && (! isset($this->by['region']) || (string) $u->region === $this->by['region']) && (! isset($this->by['department']) || $u->department_id === (int) $this->by['department']));

        return $this->count($rows->sortByDesc('joined_on')->map(fn ($u) => $this->person($u, $u->joined_on)));
    }

    private function status(): array
    {
        $is = $this->by['is'] ?? 'pending';

        return $this->count(User::where('status', $is)->with('department')->orderByDesc('id')->get()->map(fn ($u) => $this->person($u, $is === 'pending' ? $u->created_at?->toDateString() : $u->status_on)));
    }

    /** Active members who share an answer or a place. */
    private function group(): array
    {
        $rows = $this->active();
        foreach ($this->by as $key => $value) {
            if (in_array($key, ['region', 'department', 'centre'], true)) {
                $field = $key === 'region' ? 'region' : "{$key}_id";
                $rows = $rows->filter(fn ($u) => (string) $u->$field === $value);
            } elseif ($key === 'graduated') {
                $rows = $rows->whereNotNull('completed_on');
            } elseif (config("about.$key")) {
                $ids = MemberDetail::where($key, $value)->pluck('user_id')->flip();
                $rows = $rows->filter(fn ($u) => isset($ids[$u->id]));
            }
        }

        return $this->count($rows->map(fn ($u) => $this->person($u, $u->joined_on)));
    }

    private function step(): array
    {
        $users = $this->active();
        $steps = $this->growth->steps($users, isset($this->by['on']) ? $this->to : null);

        return $this->count($users->filter(fn ($u) => $steps[$u->id][$this->by['is'] ?? ''] ?? false)->map(fn ($u) => $this->person($u)));
    }

    /** Joined in one month, and took part in a month after it. The figure is their share of all who joined. */
    private function cohort(): array
    {
        $group = $this->active()->filter(fn ($u) => substr((string) $u->joined_on, 0, 7) === ($this->by['month'] ?? ''));
        $came = Analytics::took($this->a)->filter(fn ($r) => $r->day <= $this->b)->groupBy('user_id');
        $rows = $group->filter(fn ($u) => isset($came[$u->id]));

        return [$group->isEmpty() ? 0 : (int) round($rows->count() / $group->count() * 100), 'percent', $rows->map(fn ($u) => $this->person($u, $came[$u->id]->max('day')))];
    }

    private function graduates(): array { return $this->count($this->active()->filter(fn ($u) => $u->completed_on && substr($u->completed_on, 0, 10) >= $this->a && substr($u->completed_on, 0, 10) <= $this->b)->sortByDesc('completed_on')->map(fn ($u) => $this->person($u, $u->completed_on))); }

    private function team(): array { return $this->count($this->active()->where('department_id', (int) ($this->by['department'] ?? 0))->map(fn ($u) => $this->person($u))); }

    private function engaged(): array
    {
        $came = Analytics::took($this->a)->filter(fn ($r) => $r->day <= $this->b)->groupBy('user_id');
        $rows = $this->active()->filter(fn ($u) => isset($came[$u->id]) && (! isset($this->by['department']) || $u->department_id === (int) $this->by['department']));

        return $this->count($rows->map(fn ($u) => $this->person($u, $came[$u->id]->max('day')))->sortByDesc('day'));
    }

    private function drifting(): array
    {
        $last = $this->analytics->driftingAt($this->to)->pluck('last', 'id');

        return $this->count($this->active()->filter(fn ($u) => isset($last[$u->id]))->map(fn ($u) => $this->person($u, $last[$u->id]))->sortBy('day'));
    }

    // ---------- Activities ----------

    private function held()
    {
        return Activity::where('cancelled', false)->where('month_only', false)->whereBetween('starts_on', [$this->a, min($this->b, now()->toDateString())])
            ->withCount(['people as attended' => fn ($q) => $q->where('activity_user.attended', true), 'people as going' => fn ($q) => $q->where('activity_user.going', true)])->orderByDesc('starts_on')->orderByDesc('id');
    }

    private function activity(Activity $x): array { return $this->row($this->w($x, 'title'), [$x->going ? $this->say("{$x->going} signed up", "walijisajili {$x->going}") : null, $x->attended ? null : $this->say('attendance not recorded', 'mahudhurio hayajarekodiwa')], $x->starts_on, $x->attended, $x->attended ? ['next' => ['came', ['activity' => (string) $x->id]]] : []); }

    private function say(string $en, string $sw): string { return $this->sw() ? $sw : $en; }

    private function visits(): array
    {
        $rows = $this->held()->when($this->by['session'] ?? null, fn ($q, $id) => $q->where('weekly_session_id', $id))->when($this->by['activity'] ?? null, fn ($q, $id) => $q->whereKey($id))->get();
        $rows = $this->by ? $rows : $rows->where('attended', '>', 0);

        return [(int) $rows->sum('attended'), 'sum', $rows->map(fn ($x) => $this->activity($x))];
    }

    private function events(): array { return $this->count($this->held()->whereNull('weekly_session_id')->where('department_id', (int) ($this->by['department'] ?? 0))->get()->map(fn ($x) => $this->activity($x))); }

    private function came(): array
    {
        $x = Activity::findOrFail((int) ($this->by['activity'] ?? 0));

        return $this->count(User::with('department')->whereIn('id', DB::table('activity_user')->where('activity_id', $x->id)->where('attended', true)->select('user_id'))->orderBy('name')->get()->map(fn ($u) => $this->person($u)));
    }

    private function often(): array
    {
        $times = DB::table('activity_user')->where('attended', true)->whereIn('activity_id', $this->held()->pluck('id'))->groupBy('user_id')->selectRaw('user_id, count(*) as n')->pluck('n', 'user_id');
        [$least, $most] = [(int) ($this->by['least'] ?? 0), isset($this->by['most']) ? (int) $this->by['most'] : PHP_INT_MAX];

        return $this->count($this->active()->filter(fn ($u) => ($times[$u->id] ?? 0) >= $least && ($times[$u->id] ?? 0) <= $most)->map(fn ($u) => $this->person($u, null, (int) ($times[$u->id] ?? 0)))->sortByDesc('value'));
    }

    // ---------- Bible and classes ----------

    /** One line for each reader. */
    private function reading(): Collection
    {
        $reads = $this->days(DB::table('bible_reads'), 'read_on')->groupBy('user_id')->selectRaw('user_id, count(*) as n, max(read_on) as last')->get()->keyBy('user_id');

        return User::with('department')->whereIn('id', $reads->keys())->get()->map(fn ($u) => $this->person($u, $reads[$u->id]->last, (int) $reads[$u->id]->n))->sortByDesc('value');
    }

    private function chapters(): array { $r = $this->reading(); return [(int) $r->sum('value'), 'sum', $r]; }

    private function readers(): array { return $this->count($this->reading()); }

    private function week(): array { return $this->count($this->active()->where('weeks_completed', '>=', (int) ($this->by['is'] ?? 1))->map(fn ($u) => $this->person($u, null, (int) $u->weeks_completed))->sortByDesc('value')); }

    private function lessons(): array
    {
        return $this->count(DB::table('lesson_progress as p')->join('users', 'users.id', '=', 'p.user_id')->leftJoin('study_classes', 'study_classes.id', '=', 'p.study_class_id')->whereBetween('p.created_at', [$this->a, $this->b.' 23:59:59'])->orderByDesc('p.created_at')
            ->get(['users.id', 'users.name', 'p.week', 'p.created_at', 'study_classes.name as class'])->map(fn ($r) => $this->row($r->name, [$this->say("Week {$r->week}", "Wiki ya {$r->week}"), $r->class], $r->created_at, null, ['member' => $r->id])));
    }

    /** Who took one lesson of one class. */
    private function lesson(): array
    {
        $rows = ClassProgress::marks()->where('study_class_id', (int) ($this->by['class'] ?? 0))->when($this->by['week'] ?? null, fn ($q, $w) => $q->where('week', $w))->get()->keyBy('user_id');

        return $this->count(User::with('department')->whereIn('id', $rows->keys())->orderBy('name')->get()->map(fn ($u) => $this->person($u, $rows[$u->id]->created_at)));
    }

    private function certificates(): array { return $this->count($this->days(Certificate::valid(), 'awarded_on')->orderByDesc('awarded_on')->get()->map(fn ($c) => $this->row($c->name, [$c->number], $c->awarded_on, null, ['member' => $c->user_id]))); }

    // ---------- Money ----------

    private function gifts(string $status = 'confirmed')
    {
        return Contribution::with('user:id,name', 'fund:id,name_sw,name_en')->where('status', $status)->whereBetween('paid_on', [$this->a, $this->b])->when($this->by['fund'] ?? null, fn ($q, $id) => $q->where('fund_id', $id))->when($this->by['method'] ?? null, fn ($q, $m) => $q->where('method', $m))->orderByDesc('paid_on')->orderByDesc('id');
    }

    private function gift(Contribution $c, bool $own = false): array { return $this->row($this->names && ! $own ? $c->payer() : $this->say('Contribution', 'Mchango'), [$c->fund ? $this->w($c->fund) : null, $c->method, $c->receipt_no], $c->paid_on, $c->amount); }

    private function income(): array { $r = $this->gifts()->get(); return [(int) $r->sum('amount'), 'money', $r->map(fn ($c) => $this->gift($c))]; }

    private function waiting(): array { $r = $this->gifts('pending')->get(); return [(int) $r->sum('amount'), 'money', $r->map(fn ($c) => $this->gift($c))]; }

    private function givers(): array
    {
        return $this->count($this->gifts()->whereNotNull('user_id')->get()->groupBy('user_id')->map(fn ($g) => $this->row($g[0]->payer(), [$this->say($g->count().' gifts', 'michango '.$g->count())], $g->max('paid_on'), (int) $g->sum('amount'), ['money' => true, 'member' => $g[0]->user_id]))->sortByDesc('value'));
    }

    private function pledges(): array
    {
        $rows = Pledge::with('user:id,name', 'fund:id,name_sw,name_en')->where('cancelled', false)->get()->map(fn ($p) => $this->row($this->names ? $p->user?->name : $this->say('Pledge', 'Ahadi'), [$p->fund ? $this->w($p->fund) : null, $this->say('of ', 'kati ya ').'TZS '.number_format($p->amount)], $p->pledged_on, $p->paid()));

        return [(int) $rows->sum('value'), 'money', $rows->sortByDesc('value')];
    }

    private function bills(string $status = 'paid')
    {
        return Expense::with('project:id,name_sw,name_en', 'department:id,name_sw,name_en')->where('status', $status)->when($status === 'paid', fn ($q) => $q->whereBetween('paid_on', [$this->a, $this->b]))
            ->when($this->by['project'] ?? null, fn ($q, $id) => $id === 'none' ? $q->whereNull('project_id') : $q->where('project_id', $id))->when($this->by['fund'] ?? null, fn ($q, $id) => $q->where('fund_id', $id))->when($this->by['department'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
            ->when($this->by['kind'] ?? null, fn ($q, $k) => $k === 'none' ? $q->whereNull('category') : $q->where('category', $k))->orderByDesc('paid_on')->orderByDesc('id');
    }

    private function bill(Expense $e, int $sign = 1): array { return $this->row($e->description, [$e->project ? $this->w($e->project) : null, $e->department ? $this->w($e->department) : null], $e->paid_on ?? $e->created_at, $sign * $e->amount); }

    private function spent(): array { $r = $this->bills()->get(); return [(int) $r->sum('amount'), 'money', $r->map(fn ($e) => $this->bill($e))]; }

    private function unpaid(): array { $r = $this->bills('approved')->get(); return [(int) $r->sum('amount'), 'money', $r->map(fn ($e) => $this->bill($e))]; }

    /** Everything that came in and went out up to the day, the newest first. */
    private function balance(): array
    {
        $this->a = '1970-01-01';
        [$in, $out] = [$this->gifts()->get(), $this->bills()->get()];

        return [(int) $in->sum('amount') - (int) $out->sum('amount'), 'money', $in->map(fn ($c) => $this->gift($c))->concat($out->map(fn ($e) => $this->bill($e, -1)))->sortByDesc('day')];
    }

    // ---------- Departments and partners ----------

    private function tasks(): array
    {
        $is = $this->by['is'] ?? 'open';
        $q = Task::with('assignee:id,name', 'department:id,name_sw,name_en')->when($this->by['department'] ?? null, fn ($q, $id) => $q->where('department_id', $id));
        $q = match ($is) {
            'done', 'on_time' => $this->days($q, 'done_on'), 'made' => $this->days($q, 'created_at'), 'late' => $q->whereNull('done_on')->where('due_on', '<', now()->toDateString()), default => $q->whereNull('done_on'),
        };
        $rows = $q->latest('id')->get()->when($is === 'on_time', fn ($r) => $r->filter(fn ($t) => ! $t->due_on || $t->done_on <= $t->due_on));

        return $this->count($rows->map(fn ($t) => $this->row($t->title, [$t->assignee?->name, $t->department ? $this->w($t->department) : null, $t->done_on ? $this->say('finished', 'imekamilika') : ($t->due_on ? $this->say('due ', 'mwisho ').CarbonImmutable::parse($t->due_on)->format('j/n/Y') : null)], $is === 'made' ? $t->created_at : ($t->done_on ?? $t->created_at))));
    }

    private function partners(): array { return $this->count(app(PartnerPageController::class)->rows(false)->filter(fn ($c) => $c['partner_since'] && $c['partner_since'] <= $this->b)->map(fn ($c) => $this->row($c['church'], [$c['place'] ?: $c['region']], $c['partner_since']))); }

    private function requests(): array
    {
        $q = PartnerApplication::whereBetween('created_at', [$this->from->startOfDay(), $this->to->endOfDay()]);
        foreach ($this->by as $key => $value) {
            match ($key) {
                'purpose' => $value === 'training' ? $q->where('purpose', 'training') : $q->where('purpose', '!=', 'training'), 'status' => $q->where('status', $value), 'topic' => $q->where('topic', $value),
                'umbrella' => $value === 'none' ? $q->where(fn ($q) => $q->whereNull('umbrella')->orWhere('umbrella', 'none')) : $q->where('umbrella', $value), default => null,
            };
        }

        return $this->count($q->latest('id')->get()->map(fn ($p) => $this->row($p->church, [$p->topic, ['approved' => $this->say('approved', 'limekubaliwa'), 'pending' => $this->say('waiting', 'linasubiri'), 'declined' => $this->say('declined', 'limekataliwa')][$p->status] ?? $p->status], $p->created_at)));
    }

    // ---------- Care and testimonies ----------

    private function word(string $list, ?string $key): string { return Choices::word($list, (string) $key, app()->getLocale()); }

    private function testimonies(): array { return $this->count($this->days(Testimony::where('status', 'approved'), 'created_at')->when($this->by['category'] ?? null, fn ($q, $c) => $q->where('category', $c))->with('user:id,name')->latest('id')->get()->map(fn ($x) => $this->row($x->shownName() ?? $this->say('Without a name', 'Bila jina'), [$this->word('testimonies', $x->category)], $x->created_at))); }

    private function prayers(): array { return $this->count($this->days(PrayerRequest::query(), 'created_at')->when($this->by['answered'] ?? null, fn ($q) => $q->where('answered', true))->latest('id')->get(['id', 'created_at', 'answered'])->map(fn ($x) => $this->row($this->say('Prayer request', 'Ombi la kuombewa'), [$x->answered ? $this->say('answered', 'limejibiwa') : null], $x->created_at))); }

    private function followed(Collection $rows): array
    {
        return $this->count($rows->map(fn ($f) => $this->row($f->name(), [$this->word('care', $f->reason), $f->user_id ? null : $this->say('not a member', 'si mwanachama'), $f->done_on ? (isset(FollowUp::RESULTS[$f->result]) ? FollowUp::RESULTS[$f->result][$this->sw() ? 1 : 0] : $this->say('finished', 'imekamilika')) : ($f->assigned_to ? $this->say('being followed up', 'anafuatiliwa') : $this->say('waiting', 'anasubiri'))], $f->created_at, null, $f->user_id ? ['member' => $f->user_id] : [])));
    }

    private function care(): array
    {
        $q = FollowUp::with('user')->when($this->by['reason'] ?? null, fn ($q, $r) => $q->where('reason', $r));

        return $this->followed((isset($this->by['closed']) ? $q->whereBetween('done_on', [$this->a, $this->b]) : $this->days($q, 'created_at')->when(isset($this->by['done']), fn ($q) => $q->whereNotNull('done_on')))->latest('id')->get());
    }

    private function library(): array { return $this->count(Resource::where('for_class', false)->when($this->by['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))->when(isset($this->by['added']), fn ($q) => $this->days($q, 'created_at'))->latest('id')->get()->map(fn ($r) => $this->row($r->title, [], $r->created_at))); }

    // ---------- Discipleship, home groups, serving, tests (App\Services\Together) ----------

    private function mentoring(): array
    {
        $on = min($this->b, now()->toDateString());
        $q = \App\Models\Mentorship::with(['mentor:id,name', 'disciple:id,name'])->withMax(['meetings as last_on' => fn ($q) => $q->where('met_on', '<=', $on)], 'met_on')->whereNotNull('mentor_id');
        $rows = ($this->by['is'] ?? null) === 'began' ? $this->days($q, 'started_on')->get() : $q->where('started_on', '<=', $on)->where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>', $on))->get();
        if (($this->by['is'] ?? null) === 'quiet') {
            $since = CarbonImmutable::parse($on)->subDays((int) \App\Support\Operating::get('mentor_quiet'))->toDateString();
            $rows = $rows->filter(fn ($m) => ($m->last_on ?? $m->started_on) < $since);
        }

        return $this->count($rows->map(fn ($m) => $this->row($m->disciple->name, [$this->say('walks with ', 'analelewa na ').$m->mentor->name, $m->last_on ? $this->say('last met ', 'walikutana ').CarbonImmutable::parse($m->last_on)->format('j/n/Y') : $this->say('not met yet', 'bado hawajakutana')], $m->started_on)));
    }

    /** The day and the two names. What they talked about is on the page of the office; the prayer points are nowhere. */
    private function mentormeetings(): array { return $this->count($this->days(\App\Models\MentorMeeting::with(['mentorship.mentor:id,name', 'mentorship.disciple:id,name']), 'met_on')->latest('met_on')->get()->map(fn ($m) => $this->row($m->mentorship->disciple->name, [$this->say('with ', 'na ').($m->mentorship->mentor?->name ?? '–')], $m->met_on))); }

    private function grouped(): array { return $this->count(\App\Models\HomeGroup::with('people:id,name')->where('is_open', true)->where('created_at', '<=', $this->b.' 23:59:59')->orderBy('name')->get()->flatMap(fn ($g) => $g->people->sortBy('name')->map(fn ($u) => $this->row($u->name, [$g->name], substr((string) $u->pivot->created_at, 0, 10), null, ['member' => $u->id])))); }

    private function groupweeks(): array
    {
        $is = in_array($this->by['is'] ?? null, ['visitors', 'saved', 'came'], true) ? $this->by['is'] : null;
        $rows = $this->days(\App\Models\HomeGroupMeeting::with('group:id,name')->withCount('people')->where('held', true), 'met_on')->latest('met_on')->get()->each(fn ($m) => $m->came = $m->people_count + $m->visitors)->when($is, fn ($r) => $r->where($is, '>', 0));
        $out = $rows->map(fn ($m) => $this->row($m->group->name, [$m->topic, $is ? null : $this->say("{$m->people_count} came, {$m->visitors} visitors", "walikuja {$m->people_count}, wageni {$m->visitors}")], $m->met_on, $is ? $m->$is : null));

        return $is ? [(int) $rows->sum($is), 'sum', $out] : $this->count($out);
    }

    private function duties(): array
    {
        $rows = \App\Models\Duty::with(['user:id,name', 'activity'])->when($this->by['answer'] ?? null, fn ($q, $x) => $q->where('answer', $x))->when(($this->by['is'] ?? null) === 'served', fn ($q) => $q->where(fn ($q) => $q->whereNull('answer')->orWhere('answer', 'yes')))->whereHas('activity', fn ($q) => $q->where('cancelled', false)->whereBetween('starts_on', [$this->a, $this->b]))->get();

        return $this->count($rows->sortByDesc('activity.starts_on')->map(fn ($d) => $this->row($d->user->name, [$this->word('duties', $d->role), $this->w($d->activity, 'title')], $d->activity->starts_on)));
    }

    private function tested(): array
    {
        $rows = $this->days(\App\Models\TestResult::with('user:id,name')->where('tries', '>', 0), 'updated_at')->when(($this->by['is'] ?? null) === 'passed', fn ($q) => $q->whereNotNull('passed_at'))->latest('updated_at')->get();
        $names = \App\Models\StudyClass::whereIn('id', $rows->pluck('study_class_id'))->get()->mapWithKeys(fn ($c) => [$c->id => $this->sw() ? $c->name : $c->english()]);

        return $this->count($rows->map(fn ($r) => $this->row($r->user->name, [$names[$r->study_class_id] ?? null, "{$r->best}%", $r->passed_at ? $this->say('passed', 'amefaulu') : $this->say('not yet', 'bado')], $r->updated_at, null, ['member' => $r->user_id])));
    }

    // ---------- Salvation ----------

    private function saving(): array
    {
        $q = FollowUp::with('user')->where('reason', 'salvation');
        $is = $this->by['is'] ?? null;
        $q = in_array($is, ['done', 'result'], true) ? $q->whereBetween('done_on', [$this->a, $this->b]) : $this->days($q, 'created_at');
        if (isset($this->by['result'])) {
            $this->by['result'] === 'none' ? $q->whereNull('result') : $q->where('result', $this->by['result']);
        }
        match ($is) {
            'visitors' => $q->whereNull('user_id'), 'waiting' => $q->whereNull('done_on')->whereNull('assigned_to'), 'progress' => $q->whereNull('done_on')->whereNotNull('assigned_to'), default => null,
        };

        return $this->followed($q->latest('id')->get()->filter(fn ($f) => ! isset($this->by['region']) || (string) ($f->user_id ? $f->user?->region : $f->guest_region) === $this->by['region']));
    }

    /** What active members answered about themselves. */
    private function standing(): array
    {
        $told = MemberDetail::whereIn('saved', ['yes', 'no'])->get(['user_id', 'saved', 'saved_ready'])->keyBy('user_id');
        $of = fn ($u) => ! isset($told[$u->id]) ? 'unknown' : ($told[$u->id]->saved === 'yes' ? 'saved' : (in_array($told[$u->id]->saved_ready, ['talk'], true) ? 'talk' : ($told[$u->id]->saved_ready === 'yes' ? 'ready' : 'not_yet')));

        return $this->count($this->active()->filter(fn ($u) => $of($u) === ($this->by['is'] ?? ''))->map(fn ($u) => $this->person($u)));
    }

    private function savedin(): array
    {
        $when = MemberDetail::where('saved', 'yes')->whereBetween('saved_when', [substr($this->a, 0, 7), substr($this->b, 0, 7)])->pluck('saved_when', 'user_id');

        return $this->count(User::with('department')->whereIn('id', $when->keys())->orderBy('name')->get()->map(fn ($u) => $this->person($u)));
    }

    private function journeys(): array
    {
        return $this->count(DB::table('journey_ends')->leftJoin('users', 'users.id', '=', 'journey_ends.user_id')->where('was_saved', ($this->by['saved'] ?? '1') === '1')->whereBetween('ended_on', [$this->a, $this->b])->orderByDesc('ended_on')
            ->get(['users.id', 'users.name', 'ended_on'])->map(fn ($r) => $this->row($r->name ?? $this->say('A visitor', 'Mgeni'), [], $r->ended_on, null, $r->id ? ['member' => $r->id] : [])));
    }

    // ---------- One's own ----------

    private function my_visits(User $me): array
    {
        return $this->count(DB::table('activity_user')->join('activities', 'activities.id', '=', 'activity_user.activity_id')->where('user_id', $me->id)->where('attended', true)->when(! isset($this->by['all']), fn ($q) => $q->where('cancelled', false)->whereBetween('starts_on', [$this->a, $this->b]))
            ->when($this->by['title'] ?? null, fn ($q, $x) => $q->where('title_sw', $x))->orderByDesc('starts_on')->get(['title_sw', 'title_en', 'starts_on'])->map(fn ($r) => $this->row($this->w($r, 'title'), [], $r->starts_on)));
    }

    private function my_chapters(User $me): array
    {
        $rows = DB::table('bible_reads')->where('user_id', $me->id)->whereBetween('read_on', [$this->a, $this->b])->groupBy('read_on')->selectRaw('read_on, count(*) as n')->orderByDesc('read_on')->get()->map(fn ($r) => $this->row($this->say('Bible reading', 'Usomaji wa Biblia'), [], $r->read_on, (int) $r->n));

        return [(int) $rows->sum('value'), 'sum', $rows];
    }

    private function my_gifts(User $me): array { $r = $this->gifts()->where('user_id', $me->id)->get(); return [(int) $r->sum('amount'), 'money', $r->map(fn ($c) => $this->gift($c, true))]; }
}
