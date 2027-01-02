<?php

namespace App\Services;

use App\Support\Operating;
use App\Support\Choices;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\ProgrammeController;
use App\Http\Controllers\SiteController;
use App\Models\StudyClass;
use App\Models\Account;
use App\Models\Activity;
use App\Models\Album;
use App\Models\Announcement;
use App\Models\Budget;
use App\Models\Centre;
use App\Models\ClassWeek;
use App\Models\Contribution;
use App\Models\Department;
use App\Models\Expense;
use App\Models\FollowUp;
use App\Models\Fund;
use App\Models\Notice;
use App\Models\PartnerApplication;
use App\Models\PrayerRequest;
use App\Models\Task;
use App\Models\Project;
use App\Models\Testimony;
use App\Models\User;
use App\Models\WeeklySession;
use App\Support\About;
use Illuminate\Support\Facades\DB;

/**
 * Builds what one person may see. Everything the screens show comes from here,
 * so this is the one place that decides which data leaves the server.
 */
class StateBuilder
{
    public function __construct(private WeeklySchedule $schedule, private Growth $growth, private ClassClock $clock) {}

    public function for(?User $user): array
    {
        $this->schedule->ensure();
        $this->clock->tick();
        // The browser compares 'build' to know that a newer version of the app is out.
        $state = ['build' => is_file($m = public_path('build/manifest.json')) ? md5_file($m) : null, 'demo' => config('kdtc.demo'), 'test_site' => config('kdtc.test_site'), 'can_reset' => app(Codes::class)->available(), 'public' => $this->publicPage(), 'me' => null];

        if (! $user) {
            return $state;
        }

        $user = $user->fresh('department');
        $state['me'] = $this->profile($user) + ['can' => [
            'admin' => $user->isAdmin(), 'finance' => $user->handlesFinance(), 'seeFinance' => $user->seesFinance(), 'accounting' => $user->keepsBooks(),
            'staff' => $user->isStaff(), 'activities' => $user->may('activities'), 'activitiesAll' => $user->may('activities_all'),
            'classes' => $user->managesClasses(), 'care' => $user->managesCare(), 'assets' => $user->managesAssets(), 'property' => $user->isStaff() || $user->managesAssets(), 'library' => $user->managesLibrary(), 'giftings' => $user->seesGiftings(), 'bible' => $user->may('bible'),
            'attendance' => $user->takesAttendance(), 'absences' => \App\Models\Absence::mayRead($user), 'groups' => $user->managesGroups(), 'members' => $user->may('members'), 'testimonies' => $user->may('testimonies'), 'announce' => $user->may('announce'), 'projects' => $user->may('projects'),
            // Work that comes with a person, not with a permission: a guardian of a home group, a teacher of a class.
            'guides' => $user->isActive() && \App\Models\HomeGroup::where('is_open', true)->where(fn ($q) => $q->where('leader_id', $user->id)->orWhere('assistant_id', $user->id))->exists(),
            'teaches' => $user->isActive() && \App\Models\StudyClass::where('is_open', true)->where(fn ($q) => $q->where('teacher_id', $user->id)->orWhereHas('weeks', fn ($q) => $q->where('teacher_id', $user->id)))->exists(),
            'gallery' => $user->may('gallery'),
            'centre' => $user->isActive() && ($user->isAdmin() ? Centre::exists() : Centre::where('leader_id', $user->id)->exists()), 'seeReport' => $user->seesReport(), 'writeReport' => $user->may('report'), 'department' => $user->may('department'), 'analytics' => $user->isActive() ? Analytics::open($user) : [], 'sources' => $user->isActive() ? Sources::open($user) : [],
        ], 'must_change_password' => $user->must_change_password, 'place' => Chat::isYoung($user) ? 'no' : ($user->place_agreed_at ? 'on' : 'ask'), 'phone_checked' => $user->phone_checked === $user->phone, 'can_check_phone' => app(Sms::class)->ready(), 'declined_reason' => $user->declined_reason, 'wants_email' => $user->wants_email, 'wants_sms' => $user->wants_sms, 'about' => $user->details()->first()?->present()];

        if (! $user->isActive() || $user->must_change_password) {
            return $state;
        }

        $state += [
            'now' => now()->timestamp,
            'meetings' => app(Meetings::class)->today($user),
            'methods' => Choices::open('methods'),
            // Where members may pay into. The balances are only for those who see the money, below.
            'pay_to' => Account::open()->where('for_giving', true)->where('method', '!=', 'Cash')->orderBy('id')->get(['id', 'name', 'method', 'holder', 'number', 'note']),
            'departments' => Department::orderBy('id')->get(['id', 'name_sw', 'name_en', 'kind']),
            'funds' => $this->funds($user),
            'my_contributions' => $user->contributions()->orderByDesc('paid_on')->orderByDesc('id')->get()->map(fn ($c) => $this->contribution($c, $user)),
            'shared_reports' => \App\Models\ReportShare::where('user_id', $user->id)->selectRaw('count(*) as n, sum(case when opened_at is null then 1 else 0 end) as fresh')->first()?->only(['n', 'fresh']),
            'to_sign' => \App\Models\ReportSignature::where('user_id', $user->id)->whereNull('signed_at')->whereHas('report', fn ($q) => $q->whereNotNull('completed_on'))->count(),
            'my_certificate' => $user->certificate?->present(),
            // Shown on the home page, so that a mentor finds where the meetings are written.
            'walk' => ['mentor' => \App\Models\Mentorship::running()->where('disciple_id', $user->id)->first()?->mentor?->name, 'disciples' => \App\Models\Mentorship::with('disciple:id,name')->running()->where('mentor_id', $user->id)->orderBy('id')->get()->map(fn ($m) => ['id' => $m->id, 'name' => $m->disciple->name])],
            'journey_passed' => $user->completed_on === null && ClassTest::passed($user),
            // The journey is on the home page only of those who joined it, have begun it or have finished it.
            'in_journey' => $user->weeks_completed > 0 || $user->completed_on !== null || StudyClass::where('kind', 'journey')->where('is_open', true)->whereHas('students', fn ($q) => $q->whereKey($user->id))->exists(),
            'my_classes' => $this->classes($user), 'my_teaching' => $this->teaching($user), 'my_tests' => app(ClassTest::class)->waiting($user),
            'my_attendance' => DB::table('activity_user')->where('user_id', $user->id)->where('attended', true)->count(),
            'activities' => $this->activities($user),
            'lessons' => app(Calendar::class)->lessons(now()->subMonthsNoOverflow(2)->startOfMonth()->toDateString(), now()->addYears(2)->toDateString(), $user),
            'testimonies' => $this->testimonies($user),
            'prayers' => $this->prayers($user),
            'announcements' => $this->announcements($user),
            'centres' => Centre::orderBy('name')->get(['id', 'name', 'church', 'region', 'contact', 'is_open', ...($user->isAdmin() ? ['leader_id'] : [])]),
            'notices' => Notice::where('user_id', $user->id)->latest('id')->limit(20)->get()
                ->map(fn ($n) => $n->only(['id', 'text_sw', 'text_en', 'page']) + ['read' => (bool) $n->read_at, 'date' => $n->created_at->toDateString(), 'time' => $n->created_at->format('H:i')]),
            'counts' => [
                'chat' => app(Chat::class)->badge($user),
                'chat_reports' => $user->isAdmin() ? app(Chat::class)->openReports($user) : 0,
                'tasks' => Task::where('assigned_to', $user->id)->whereNull('done_on')->count(),
                'roster' => \App\Models\Duty::where('user_id', $user->id)->whereNull('answer')->whereHas('activity', fn ($q) => $q->where('cancelled', false)->where('starts_on', '>=', now()->toDateString()))->count(),
                'mentors' => $user->managesCare() ? \App\Models\Mentorship::waiting()->count() : 0,
                'groups' => \App\Models\HomeGroup::with('meetings')->where('is_open', true)->where(fn ($q) => $q->where('leader_id', $user->id)->orWhere('assistant_id', $user->id))->get()->filter->isLate()->count(),
                'bible' => app(BibleReading::class)->waits($user) ? 1 : 0,
                'growth' => $this->growth->isDue($user) ? 1 : 0,
                'attendance' => $user->takesAttendance() ? AttendanceController::unticked()->count() : 0,
                'absences' => \App\Models\Absence::mayRead($user) ? \App\Models\Absence::readBy($user)->whereNull('seen_at')->where('user_id', '!=', $user->id)->between(now()->toDateString(), now()->addYear()->toDateString())->count() : 0,
                'partners' => $user->isAdmin() ? PartnerApplication::where('status', 'pending')->count() : 0,
                // Given to this person, and for those who manage care also the ones nobody was given.
                'care' => FollowUp::whereNull('done_on')->where(fn ($q) => $q->where('assigned_to', $user->id)->when($user->managesCare(), fn ($q) => $q->orWhereNull('assigned_to')))->count(),
            ],
        ];

        if ($user->role !== 'member') {
            $state['people'] = User::active()->orderBy('name')->get(['id', 'name']);
        }
        if ($user->isStaff()) {
            $state['team'] = $user->isAdmin() ? [] : User::active()->where('department_id', $user->department_id ?? 0)->orderBy('name')->get(['id', 'name', 'phone', 'position']);
            $state['expenses'] = $this->expenses($user);
            $state['department_budgets'] = $this->budgets($user);
            $state['projects'] = $this->projects();
        }
        if ($user->seesFinance()) {
            $state['pending_contributions'] = Contribution::with('user', 'pledge')->where('status', 'pending')->orderBy('id')->get()->map(fn ($c) => $this->contribution($c, $user));
            $state['reports'] = $this->reports();
            $balances = app(Accounts::class)->balances();
            $state['accounts'] = Account::orderBy('id')->get(['id', 'name', 'method', 'is_open'])->map(fn ($a) => $a->toArray() + ['balance' => $balances[$a->id]]);
        }
        if ($user->handlesFinance()) {
            $state['calling_amount'] = app(CallingGift::class)->amount();
        }
        if ($user->may('members')) {
            $state['members'] = User::orderBy('name')->get()->map(fn ($u) => $this->profile($u) + ['can_manage' => $user->managesAccountOf($u)] + $u->only(['status_reason', 'status_on']));
        }
        if ($user->isAdmin()) {
            $state['calling_gift'] = app(CallingGift::class)->setting();
            $state['weekly'] = WeeklySession::kept()->get(['id', 'is_open', 'weekday', 'start_time', 'title_sw', 'title_en', 'place_sw', 'place_en', 'meeting_url', 'about_sw', 'about_en', 'coordinator', 'coordinator_phone', 'picture_version', 'picture_en_version'])->makeVisible('meeting_url')->toBase()->map(fn ($w) => $w->toArray() + ProgrammeController::pictures($w, 'weekly'));
        }

        return $state;
    }

    public function publicPage(): array
    {
        $campaign = Fund::where('is_campaign', true)->where('is_open', true)->first();

        return [
            'programmes' => Activity::upcoming()->where('is_public', true)->exists() ? [1] : [],   // only whether there are any; the rest is public/programmes
            'testimonies' => Testimony::with('user')->where('status', 'approved')->where('on_public_page', true)->where('public_consent', true)
                ->latest('id')->limit(12)->get()->map(fn ($t) => ['title' => $t->title, 'body' => $t->body, 'name' => $t->shownName(), 'date' => $t->created_at->toDateString(), 'photo' => $t->photoApproved() ? $t->photoUrl() : null]),
            'campaign' => $campaign ? ['name_sw' => $campaign->name_sw, 'name_en' => $campaign->name_en, 'goal' => $campaign->goal,
                'raised' => (int) $campaign->contributions()->where('status', 'confirmed')->sum('amount')] : null,
            'contact' => SiteController::contact(),
            'testimony_words' => ['min' => Operating::get('testimony_min'), 'max' => Operating::get('testimony_max')],
            'choices' => Choices::present(), 'rules' => Operating::all(),
            'about' => About::questions(),
            'front' => SiteController::front(),
            'departments' => Department::orderBy('id')->get(['id', 'name_sw', 'name_en']),
            'centres' => Centre::where('is_open', true)->orderBy('name')->get(['id', 'name', 'church', 'region']),
        ];
    }

    private function profile(User $u): array
    {
        return $u->only(['id', 'name', 'phone', 'email', 'region', 'church', 'department_id', 'position', 'role', 'status', 'weeks_completed', 'joined_on', 'centre_id', 'completed_on'])
            + ['phone_ok' => $u->phone_checked !== null && $u->phone_checked === $u->phone, 'registered_at' => $u->created_at?->format('Y-m-d H:i')]
            + ['leadership_id' => $u->leadership()?->id, 'title_sw' => $u->title()[0], 'title_en' => $u->title()[1], 'office_key' => $u->office_key, 'role_name_sw' => $u->leadership()?->name_sw, 'role_name_en' => $u->leadership()?->name_en]
            + ['photo' => $u->photo_version ? "/photos/members/{$u->id}?v={$u->photo_version}" : null];
    }

    private function funds(User $user)
    {
        $in = Contribution::where('status', 'confirmed')->groupBy('fund_id')->selectRaw('fund_id, sum(amount) as total')->pluck('total', 'fund_id');
        $out = Expense::where('status', 'paid')->groupBy('fund_id')->selectRaw('fund_id, sum(amount) as total')->pluck('total', 'fund_id');

        return Fund::orderBy('id')->get()->map(function (Fund $f) use ($in, $out, $user) {
            $row = $f->only(['id', 'name_sw', 'name_en', 'goal', 'is_campaign', 'is_open']);
            if ($user->isStaff() || $f->is_campaign) {
                $row['received'] = (int) ($in[$f->id] ?? 0);
            }
            if ($user->isStaff()) {
                $row['balance'] = (int) ($in[$f->id] ?? 0) - (int) ($out[$f->id] ?? 0);
            }

            return $row;
        });
    }

    public function contribution(Contribution $c, User $viewer): array
    {
        return $c->only(['id', 'fund_id', 'amount', 'method', 'reference', 'paid_on', 'status', 'receipt_no', 'purpose', 'pledge_id', 'account_id', 'declined_reason'])
            + ['can_confirm' => $c->status === 'pending' && $viewer->seesFinance() && $viewer->mayConfirm($c)]
            + ($c->pledge_id && $c->status === 'pending' && $c->pledge ? ['pledge' => ['amount' => $c->pledge->amount, 'paid' => $c->pledge->paid()]] : []) + ['payer' => $c->payer(), 'mine' => $c->user_id === $viewer->id];
    }

    private function activityBase(Activity $a): array
    {
        return $a->only(['id', 'title_sw', 'title_en', 'details_sw', 'details_en', 'starts_on', 'ends_on', 'month_only', 'start_time', 'department_id']);
    }

    private function activities(User $user)
    {
        $albums = Album::seenBy($user)->whereNotNull('activity_id')->pluck('id', 'activity_id');
        $gone = \App\Models\Absence::whereNotNull('activity_id')->selectRaw('activity_id, count(*) as n')->groupBy('activity_id')->pluck('n', 'activity_id');
        $away = \App\Models\Absence::where('user_id', $user->id)->whereNotNull('activity_id')->pluck('activity_id')->flip();

        return Activity::with(['people:id', 'weeklySession:id,meeting_url'])->where('cancelled', false)
            ->where('starts_on', '>=', now()->subMonthsNoOverflow(2)->startOfMonth()->toDateString())->orderBy('starts_on')->orderBy('start_time')->get()
            ->map(function (Activity $a) use ($user, $albums, $away, $gone) {
                $going = $a->people->where('pivot.going', true)->pluck('id');
                $attended = $a->people->where('pivot.attended', true)->pluck('id');
                $manage = $user->managesActivitiesOf($a->department_id);
                $upcoming = $a->month_only ? substr($a->starts_on, 0, 7) >= now()->format('Y-m') : ($a->ends_on ?? $a->starts_on) >= now()->toDateString();

                return $this->activityBase($a) + [
                    'upcoming' => $upcoming, 'weekly' => (bool) $a->weekly_session_id, 'session' => $a->weekly_session_id, 'is_public' => $a->is_public, 'going' => $going->contains($user->id), 'attended' => $attended->contains($user->id), 'away' => $away->has($a->id),
                    'going_count' => $going->count(), 'can_manage' => $manage, 'album' => $albums[$a->id] ?? null,
                    'meeting' => $upcoming ? Meetings::ofActivity($a, $manage, $going->contains($user->id)) : null,
                ] + ($user->takesAttendance() ? ['away_count' => (int) ($gone[$a->id] ?? 0)] : []) + ($manage ? $a->only(['about_sw', 'about_en', 'coordinator', 'coordinator_phone']) + ProgrammeController::pictures($a, 'activity') + ['meeting_url' => $a->meeting_url, 'weekly_link' => (bool) $a->weeklySession?->meeting_url, 'study_class_id' => $a->study_class_id, 'topic' => $a->topic, 'series' => $a->series, 'going_ids' => $going->values(), 'attended_ids' => $attended->values()] : []);
            });
    }

    private function testimonies(User $user)
    {
        return Testimony::with(['user', 'amens:id'])->latest('id')
            ->when(! $user->may('testimonies'), fn ($q) => $q->where(fn ($q) => $q->where('status', 'approved')->orWhere('user_id', $user->id)))
            ->limit(200)->get()->map(function (Testimony $t) use ($user) {
                $mine = $t->user_id === $user->id;
                $row = $t->only(['id', 'category', 'title', 'body', 'status', 'on_public_page']) + [
                    'mine' => $mine, 'name' => $t->shownName(), 'date' => $t->created_at->toDateString(),
                    'photo' => $t->photoApproved() || ($t->wantsPhoto() && ($mine || $user->may('testimonies'))) ? $t->photoUrl() : null,
                    'amens' => $t->amens->count(), 'amened' => $t->amens->contains('id', $user->id),
                ];

                return $mine || $user->may('testimonies') ? $row + $t->only(['name_display', 'public_consent', 'show_photo', 'declined_reason']) + ['photo_waiting' => $t->wantsPhoto() && ! $t->photoApproved()] : $row;
            });
    }

    private function prayers(User $user)
    {
        return PrayerRequest::with(['user', 'praying:id'])->latest('id')
            ->when(! $user->seesTeamPrayers(), fn ($q) => $q->where(fn ($q) => $q->where('visibility', 'all')->orWhere('user_id', $user->id)))
            ->limit(200)->get()->map(fn (PrayerRequest $p) => $p->only(['id', 'body', 'visibility', 'answered']) + [
                'name' => $p->user?->name, 'mine' => $p->user_id === $user->id, 'date' => $p->created_at->toDateString(),
                'count' => $p->praying->count(), 'praying' => $p->praying->contains('id', $user->id),
            ]);
    }

    private function announcements(User $user)
    {
        return Announcement::with('user:id,name')->latest('id')
            ->when(! $user->isAdmin(), fn ($q) => $q->where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', $user->department_id ?? 0)))
            ->limit(20)->get()->map(fn ($a) => $a->only(['id', 'title', 'body', 'department_id']) + [
                'date' => $a->created_at->toDateString(), 'can_delete' => $user->isAdmin() || $a->user_id === $user->id,
            ]);
    }

    /** @param array{0: ?string, 1: ?string} $dates */
    public function expenses(User $user, array $dates = [null, null])
    {
        $usual = User::approvers()->orderBy('name')->get(['id', 'name']);
        $forAdmins = User::otherApprovers(null)->orderBy('name')->get(['id', 'name']);
        $names = fn ($list, $e) => $list->where('id', '!=', $e->user_id)->pluck('name')->values();

        return Expense::with('user')->when(! $user->seesFinance() && ! $user->approvesExpenses(), fn ($q) => $q->where('department_id', $user->department_id ?? 0))
            ->when($dates[0], fn ($q) => $q->happened(...$dates))->latest('id')->limit($dates[0] ? 1000 : 200)->get()->map(fn (Expense $e) => $e->only(['id', 'project_id', 'department_id', 'fund_id', 'description', 'amount', 'requested_on', 'paid_on', 'status', 'reason', 'account_id', 'category']) + [
                'by' => $e->user?->name, 'mine' => $e->user_id === $user->id, 'can_approve' => $user->mayApprove($e),
                // Who the request is waiting for, so nobody has to guess.
                'waits_for' => $e->status === 'requested' ? $names($e->user?->role === 'admin' ? $forAdmins : $usual, $e) : [], 'can_pay' => $e->status === 'approved' && $user->handlesFinance(),
            ]);
    }

    /** This year's budget of each department that has one, and what is paid or already approved out of it. Shown when money is asked for. */
    private function budgets(User $user)
    {
        $from = now()->startOfYear()->toDateString();
        $used = Expense::where(fn ($q) => $q->where(fn ($q) => $q->where('status', 'paid')->where('paid_on', '>=', $from))->orWhere('status', 'approved'))->groupBy('department_id')->selectRaw('department_id, sum(amount) as total')->pluck('total', 'department_id');

        return Budget::where('year', now()->year)->where('amount', '>', 0)->when(! $user->seesFinance() && ! $user->approvesExpenses(), fn ($q) => $q->where('department_id', $user->department_id ?? 0))
            ->get()->map(fn (Budget $b) => ['department_id' => $b->department_id, 'budget' => $b->amount, 'used' => (int) ($used[$b->department_id] ?? 0)]);
    }

    private function projects()
    {
        $sums = Expense::whereIn('status', ['paid', 'approved', 'requested'])->groupBy('project_id', 'status')->selectRaw('project_id, status, sum(amount) as total')->get();
        $of = fn ($id, $status) => (int) ($sums->first(fn ($r) => $r->project_id === $id && $r->status === $status)?->total ?? 0);

        return Project::orderByDesc('is_open')->orderBy('id')->get()->map(fn ($p) => $p->only(['id', 'name_sw', 'name_en', 'nature', 'fund_id', 'budget', 'starts_on', 'ends_on', 'is_open'])
            + ['spent' => $of($p->id, 'paid'), 'approved' => $of($p->id, 'approved'), 'requested' => $of($p->id, 'requested')]);
    }

    private function reports(): array
    {
        $since = now()->startOfMonth()->subMonths(5);
        $sumByMonth = fn ($query) => $query->where('paid_on', '>=', $since->toDateString())->groupBy('paid_on')
            ->selectRaw('paid_on, sum(amount) as total')->get()->groupBy(fn ($r) => substr($r->paid_on, 0, 7))->map(fn ($g) => (int) $g->sum('total'));
        $in = $sumByMonth(Contribution::where('status', 'confirmed'));
        $out = $sumByMonth(Expense::where('status', 'paid'));
        $months = collect(range(0, 5))->map(fn ($i) => $since->copy()->addMonths($i)->format('Y-m'));

        return [
            'months' => $months->map(fn ($m) => ['month' => $m, 'in' => $in[$m] ?? 0, 'out' => $out[$m] ?? 0]),
            'received' => (int) Contribution::where('status', 'confirmed')->sum('amount'),
            'spent' => (int) Expense::where('status', 'paid')->sum('amount'),
            'by_department' => Expense::where('status', 'paid')->groupBy('department_id')->selectRaw('department_id, sum(amount) as total')->get()
                ->map(fn ($r) => ['department_id' => $r->department_id, 'total' => (int) $r->total])->sortByDesc('total')->values(),
            'attendance' => Activity::withCount(['people as attended' => fn ($q) => $q->where('activity_user.attended', true)])
                ->where('starts_on', '<=', now()->toDateString())->where('month_only', false)->where('cancelled', false)->latest('starts_on')->limit(30)->get()
                ->where('attended', '>', 0)->take(8)->reverse()->values()->map(fn ($a) => $a->only(['title_sw', 'title_en', 'starts_on', 'attended'])),
            'members' => ['active' => User::active()->count(), 'pending' => User::where('status', 'pending')->count(), 'completed' => User::active()->whereNotNull('completed_on')->count()],
        ];
    }

    /** The open classes this person teaches, whole or in part, the first to start on top. */
    private function teaching(User $user): \Illuminate\Support\Collection
    {
        return StudyClass::where('is_open', true)->where(fn ($q) => $q->where('teacher_id', $user->id)->orWhereHas('weeks', fn ($q) => $q->where('teacher_id', $user->id)))->withCount('students')->byDate()->get()
            ->map(fn (StudyClass $c) => $c->only(['id', 'name', 'name_en', 'kind', 'lessons']) + ['starts_on' => $c->isUndated() ? null : $c->starts_on, 'students' => $c->students_count, 'main' => $c->teacher_id === $user->id]);
    }

    /** How far this member is in each class they joined, besides the journey (users.weeks_completed). */
    private function classes(User $user): \Illuminate\Support\Collection
    {
        $all = StudyClass::where('kind', '!=', 'journey')->whereHas('students', fn ($q) => $q->whereKey($user->id))->with(['graduates' => fn ($q) => $q->whereKey($user->id)])->latest('id')->limit(12)->get()->sortBy('starts_on')->values();
        $took = $all->isEmpty() ? collect() : DB::table('class_attendance')->join('class_weeks', 'class_weeks.id', '=', 'class_week_id')->where('user_id', $user->id)->whereIn('study_class_id', $all->pluck('id'))->orderBy('week')->get(['study_class_id', 'week'])->groupBy('study_class_id');

        return $all->map(fn (StudyClass $c) => $c->only(['id', 'name', 'name_en', 'lessons']) + ['needed' => $c->needed(), 'passed' => ClassTest::passed($user, $c), 'weeks' => ($took[$c->id] ?? collect())->pluck('week'), 'graduated_on' => $c->graduates->first()?->pivot->graduated_on, 'certificate' => $user->classCertificates->firstWhere('study_class_id', $c->id)?->present()]);
    }
}
