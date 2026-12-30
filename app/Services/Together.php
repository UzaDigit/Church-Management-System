<?php

namespace App\Services;

use App\Models\Album;
use App\Models\AlbumPhoto;
use App\Models\Announcement;
use App\Models\Budget;
use App\Models\BudgetYear;
use App\Models\ChatMessage;
use App\Models\Department;
use App\Models\Duty;
use App\Models\Expense;
use App\Models\HomeGroup;
use App\Models\HomeGroupMeeting;
use App\Models\MentorMeeting;
use App\Models\Mentorship;
use App\Models\StudyClass;
use App\Models\TestResult;
use App\Models\User;
use App\Support\Choices;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Figures of the newer work for the KDTC report and the advanced analytics: one-to-one discipleship, home groups, the serving roster, the tests of the classes,
 * pictures and messages, and the budget. Each block brings its own words in both languages, so the screen (FigureBlocks.vue) and the Word and Excel files show the
 * same without knowing what it is about: title, cards [en, sw, number, source], a table and a note. Prayer points and messages are never read, only counted.
 */
class Together
{
    private string $a;

    private string $b;

    private function span(CarbonImmutable $from, CarbonImmutable $to): void { [$this->a, $this->b] = [$from->toDateString(), $to->toDateString()]; }

    private function days($query, string $column) { return $query->whereBetween($column, [$this->a, $this->b.' 23:59:59']); }

    /** The last day that has already come. */
    private function until(): string { return min($this->b, now()->toDateString()); }

    private function block(string $key, string $en, string $sw, array $cards, array $head = [], iterable $rows = [], ?array $note = null): array
    {
        return ['key' => $key, 'title' => [$en, $sw], 'cards' => $cards, 'head' => $head, 'rows' => collect($rows)->values()->all(), 'note' => $note];
    }

    /** @return array<int, array> discipleship, home groups and serving */
    public function people(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->span($from, $to);

        return [$this->discipling(), $this->groups(), $this->serving(), $this->away()];
    }

    private function discipling(): array
    {
        // As it stood on the last day of the period.
        $on = $this->until();
        $pairs = Mentorship::withMax(['meetings as last_on' => fn ($q) => $q->where('met_on', '<=', $on)], 'met_on')->whereNotNull('mentor_id')->where('started_on', '<=', $on)->where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>', $on))->get();
        $met = $this->days(MentorMeeting::query(), 'met_on')->count();
        $members = User::active()->count();
        $has = $pairs->pluck('disciple_id')->unique();
        $quiet = CarbonImmutable::parse($on)->subDays((int) \App\Support\Operating::get('mentor_quiet'))->toDateString();
        $ended = $this->days(Mentorship::query(), 'ended_on')->pluck('ended_why');

        return $this->block('discipling', 'One-to-one discipleship', 'Ulezi wa kiroho', [
            ['Members with a mentor', 'Wenye mlezi', $has->count(), ['mentoring', []]],
            ['Mentors', 'Walezi', $pairs->pluck('mentor_id')->unique()->count(), null],
            ['Meetings in this period', 'Mikutano kipindi hiki', $met, ['mentormeetings', []]],
            ['Disciples who now disciple others', 'Wanafunzi wanaowalea wengine', $has->intersect($pairs->pluck('mentor_id'))->count(), null],
            ['Began in this period', 'Walioanza kipindi hiki', $this->days(Mentorship::whereNotNull('mentor_id'), 'started_on')->count(), ['mentoring', ['is' => 'began']]],
            ['Finished as mature', 'Waliokomaa', $ended->filter(fn ($w) => $w === 'grown')->count(), null],
            ['Not met for long', 'Muda mrefu bila kukutana', $pairs->filter(fn ($m) => ($m->last_on ?? $m->started_on) < $quiet)->count(), ['mentoring', ['is' => 'quiet']]],
            ['Asked and still waiting', 'Walioomba, bado wanasubiri', Mentorship::waiting()->where('created_at', '<=', "$on 23:59:59")->count(), null],
        ], [], [],
            $members ? ["{$has->count()} of $members active members have someone who walks with them.", "Wanachama {$has->count()} kati ya $members walio hai wana mtu wa kutembea naye."] : null);
    }

    private function groups(): array
    {
        $groups = HomeGroup::with('leader:id,name')->withCount('people')->where('created_at', '<=', $this->b.' 23:59:59')->orderBy('name')->get();
        $weeks = $this->days(HomeGroupMeeting::withCount('people'), 'met_on')->get();
        $held = $weeks->where('held', true);
        $average = fn ($rows) => $rows->count() ? (int) round($rows->avg(fn ($m) => $m->people_count + $m->visitors)) : 0;

        return $this->block('groups', 'Home groups', 'Vikundi vya nyumbani', [
            ['Groups', 'Vikundi', $groups->where('is_open', true)->count(), null], ['People in groups', 'Watu kwenye vikundi', $groups->where('is_open', true)->sum('people_count'), ['grouped', []]], ['Meetings held', 'Mikutano iliyofanyika', $held->count(), ['groupweeks', []]], ['Average attendance', 'Wastani wa mahudhurio', $average($held), null],
            ['Visitors', 'Wageni', $held->sum('visitors'), ['groupweeks', ['is' => 'visitors']]], ['Received Jesus', 'Walimpokea Yesu', $held->sum('saved'), ['groupweeks', ['is' => 'saved']]],
        ], [['Group', 'Kikundi'], ['Guardian', 'Mlezi'], ['People', 'Watu'], ['Meetings', 'Mikutano'], ['Average', 'Wastani'], ['Visitors', 'Wageni'], ['Received Jesus', 'Walimpokea Yesu']],
            $groups->filter(fn ($g) => $g->is_open || $held->contains('home_group_id', $g->id))->map(fn ($g) => [$g->name.($g->region && ! str_contains($g->name, $g->region) ? " ({$g->region})" : ''), $g->leader?->name ?? '–', $g->people_count, ($mine = $held->where('home_group_id', $g->id))->count(), $average($mine), $mine->sum('visitors'), $mine->sum('saved')]));
    }

    private function serving(): array
    {
        $rows = Duty::with('activity:id,starts_on')->whereHas('activity', fn ($q) => $q->where('cancelled', false)->whereBetween('starts_on', [$this->a, $this->b]))->get();
        $on = $rows->where('answer', '!=', 'no');

        return $this->block('serving', 'Serving', 'Kuhudumu', [
            ['Duties given', 'Zamu zilizopangwa', $rows->count(), ['duties', []]], ['People who serve', 'Watu wanaohudumu', $on->pluck('user_id')->unique()->count(), null], ['Events with a roster', 'Matukio yenye zamu', $rows->pluck('activity_id')->unique()->count(), null],
            ['Could not serve', 'Hawakuweza', $rows->where('answer', 'no')->count(), ['duties', ['answer' => 'no']]],
        ], [['Duty', 'Zamu'], ['Times', 'Mara'], ['People', 'Watu']],
            $on->groupBy('role')->map(fn ($g, $role) => [[Choices::word('duties', $role, 'en'), Choices::word('duties', $role, 'sw')], $g->count(), $g->pluck('user_id')->unique()->count()])->sortByDesc(fn ($r) => $r[1]));
    }

    /** Members who said beforehand that they would miss an event or a lesson. */
    private function away(): array
    {
        $rows = \App\Models\Absence::between($this->a, $this->b)->get(['user_id', 'activity_id', 'class_week_id', 'reason']);

        return $this->block('away', 'Told the leaders they would not attend', 'Waliotoa taarifa kuwa hawatahudhuria', [
            ['Notices', 'Taarifa', $rows->count(), null], ['Members', 'Wanachama', $rows->pluck('user_id')->unique()->count(), null], ['For events', 'Za matukio', $rows->whereNotNull('activity_id')->count(), null], ['For class lessons', 'Za masomo ya darasa', $rows->whereNotNull('class_week_id')->count(), null],
        ], [['Reason', 'Sababu'], ['Times', 'Mara'], ['People', 'Watu']],
            $rows->groupBy('reason')->map(fn ($g, $r) => [[Choices::word('absence', $r, 'en'), Choices::word('absence', $r, 'sw')], $g->count(), $g->pluck('user_id')->unique()->count()])->sortByDesc(1));
    }

    /** The test each class ends with. A try is counted where it stands now: the last one and the best. */
    public function tests(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->span($from, $to);
        $all = $this->days(TestResult::where('tries', '>', 0), 'updated_at')->get();
        $classes = StudyClass::whereIn('id', $all->pluck('study_class_id')->unique())->get()->keyBy('id');
        $test = app(ClassTest::class);

        return $this->block('tests', 'Tests of the classes', 'Majaribio ya madarasa', [
            ['Took a test', 'Waliofanya jaribio', $all->count(), ['tested', []]], ['Passed', 'Waliofaulu', $all->whereNotNull('passed_at')->count(), ['tested', ['is' => 'passed']]],
            ['Average of the best marks, %', 'Wastani wa alama za juu, %', (int) round($all->avg('best') ?? 0), null], ['Average tries', 'Wastani wa majaribio', round($all->avg('tries') ?? 0, 1), null],
        ], [['Class', 'Darasa'], ['Took it', 'Waliofanya'], ['Passed', 'Waliofaulu'], ['Average, %', 'Wastani, %'], ['Lessons most often missed', 'Masomo yaliyokosewa zaidi']],
            $all->groupBy('study_class_id')->map(function ($g, $id) use ($classes, $test) {
                $weak = $g->flatMap(fn ($r) => $test->weak($r))->countBy()->sortDesc()->take(3)->keys()->sort()->implode(', ');

                return [[$classes[$id]->english(), $classes[$id]->name], $g->count(), $g->whereNotNull('passed_at')->count(), (int) round($g->avg('best')), $weak ?: '–'];
            }), ['Pass mark: '.ClassTest::pass().'%. A student needs it, and '.\App\Support\Operating::get('graduate_weeks').' lessons, to graduate.', 'Alama ya kufaulu: '.ClassTest::pass().'%. Mwanafunzi anahitaji kuifikia, pamoja na masomo '.\App\Support\Operating::get('graduate_weeks').', ili ahitimu.']);
    }

    /** What students knew before a class and after it, for those who first took the test after it in this period. */
    public function improved(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->span($from, $to);

        return app(Improvement::class)->classes(fn ($q) => $q->whereBetween('first_at', [$this->a.' 00:00:00', $this->b.' 23:59:59']));
    }

    /** Pictures, announcements and chat, counted only. */
    public function reach(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->span($from, $to);
        $chat = $this->days(ChatMessage::where('type', '!=', 'system')->whereNull('deleted_at'), 'created_at');

        return $this->block('reach', 'Pictures and messages', 'Picha na mawasiliano', [
            ['Events with pictures', 'Matukio yenye picha', $this->days(Album::whereHas('photos'), 'created_at')->count(), null], ['Pictures and videos', 'Picha na video', $this->days(AlbumPhoto::query(), 'created_at')->count(), null],
            ['Announcements', 'Matangazo', $this->days(Announcement::query(), 'created_at')->count(), null], ['Chat messages', 'Ujumbe wa mazungumzo', (clone $chat)->count(), null], ['People who wrote in the chat', 'Walioandika kwenye mazungumzo', (clone $chat)->distinct()->count('user_id'), null],
        ]);
    }

    /** The approved budget of the year against what was paid from the first of January to the end of the period. */
    public function budget(CarbonImmutable $to): array
    {
        $year = $to->year;
        $given = Budget::where('year', $year)->where('amount', '>', 0)->pluck('amount', 'department_id');
        $spent = Expense::where('status', 'paid')->whereBetween('paid_on', ["$year-01-01", $to->toDateString()])->groupBy('department_id')->selectRaw('department_id, sum(amount) as n')->pluck('n', 'department_id');
        $total = (int) (BudgetYear::where('year', $year)->value('total') ?: $given->sum());
        $row = fn ($name, int $plan, int $used) => [$name, $plan, $used, $plan - $used, $plan ? round($used * 100 / $plan).'%' : '–'];

        return $this->block('budget', "Budget of $year, TZS", "Bajeti ya $year, TZS", [], [['Department', 'Idara'], ['Budget', 'Bajeti'], ['Spent', 'Imetumika'], ['Left', 'Imebaki'], ['Used', 'Imetumika %']],
            $total ? [...Department::orderBy('id')->get()->filter(fn ($d) => isset($given[$d->id]) || isset($spent[$d->id]))->map(fn ($d) => $row([$d->name_en, $d->name_sw], (int) ($given[$d->id] ?? 0), (int) ($spent[$d->id] ?? 0))), $row(['The whole of KDTC', 'KDTC yote'], $total, (int) $spent->sum())] : []);
    }

    /** Duties of the people of one department, for its report. */
    public function served(int $department, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return DB::table('duties')->join('activities', 'activities.id', '=', 'activity_id')->join('users', 'users.id', '=', 'duties.user_id')->where('users.department_id', $department)->where('cancelled', false)->whereBetween('starts_on', [$from->toDateString(), min($to->toDateString(), now()->toDateString())])
            ->where(fn ($q) => $q->whereNull('answer')->orWhere('answer', 'yes'))->count();
    }
}
