<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\BiblePlan;
use App\Models\Notice;
use App\Models\Setting;
use App\Models\User;
use App\Services\BibleReading;
use App\Support\BibleText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Reading the whole Bible: the member's calendar, and the reports for those with the permission 'bible'. */
class BibleController extends Controller
{
    public function __construct(private BibleReading $bible) {}

    public function index(Request $request)
    {
        $plan = BiblePlan::find($request->user()->id);

        return ['books' => $this->books(), 'paces' => config('bible.paces'), 'versions' => BibleText::open(), 'mine' => $plan ? $this->mine($plan) : null];
    }

    private function mine(BiblePlan $plan): array
    {
        $reads = $this->bible->reads($plan->user_id);

        return $this->bible->progress(collect([$plan]))[$plan->user_id] + ['reads' => (object) $reads->all(), 'calendar' => $this->bible->calendar($plan, $reads), 'streak' => $this->bible->streak($reads)];
    }

    /** Begins today, or shares out what is left again from today. What was read stays read. */
    public function start(Request $request)
    {
        $days = (int) $request->validate(['days' => 'required|integer|between:30,1100'])['days'];
        $plan = BiblePlan::find($request->user()->id);
        abort_if($plan?->finished_on !== null, 409, __('You have finished. Begin again to read it once more.'));
        $today = now()->toDateString();
        $plan ? $plan->update(['started_on' => $today, 'days' => $days]) : BiblePlan::create(['user_id' => $request->user()->id, 'first_on' => $today, 'started_on' => $today, 'days' => $days]);

        return $this->done(__('Your calendar is ready.'));
    }

    /** After the whole Bible: from the beginning once more. */
    public function again(Request $request)
    {
        $days = (int) $request->validate(['days' => 'required|integer|between:30,1100'])['days'];
        $plan = BiblePlan::findOrFail($request->user()->id);
        abort_unless($plan->finished_on, 409);
        DB::transaction(function () use ($plan, $days) {
            DB::table('bible_reads')->where('user_id', $plan->user_id)->delete();
            $plan->update(['started_on' => now()->toDateString(), 'days' => $days, 'finished_on' => null]);
        });

        return $this->done(__('Your calendar is ready.'));
    }

    /** One chapter, or several at once. The day is always today. */
    public function read(Request $request)
    {
        $data = $request->validate(['chapters' => 'required|array|min:1|max:160', 'chapters.*' => 'integer|distinct|between:1,'.config('bible.all'), 'read' => 'required|boolean']);
        $id = $request->user()->id;
        $plan = BiblePlan::findOrFail($id);
        abort_if($plan->finished_on !== null, 409, __('You have finished. Begin again to read it once more.'));
        $rows = DB::table('bible_reads');
        $data['read'] ? $rows->insertOrIgnore(array_map(fn ($c) => ['user_id' => $id, 'chapter' => $c, 'read_on' => now()->toDateString()], $data['chapters'])) : $rows->where('user_id', $id)->whereIn('chapter', $data['chapters'])->delete();
        $finished = $data['read'] && DB::table('bible_reads')->where('user_id', $id)->count() >= config('bible.all');
        if ($finished) {
            $plan->update(['finished_on' => now()->toDateString(), 'times' => $plan->times + 1]);
            $name = $request->user()->name;
            Notice::send(User::office('bible'), "$name has read the whole Bible.", "$name amemaliza kusoma Biblia nzima.", 'bible-report', 'bible_done');
            Notice::send($id, 'Praise God! You have read the whole Bible.', 'Mungu asifiwe! Umemaliza kusoma Biblia nzima.', 'bible', 'bible_done', self: true);
        }

        return ['mine' => $this->mine($plan->fresh()), 'finished' => $finished];
    }

    // ---------- The text ----------

    /** Verses with these words in one version. A single word of two letters would find half the Bible. */
    public function search(Request $request)
    {
        $data = $request->validate(['q' => 'required|string|min:3|max:80', 'v' => ['required', Rule::in(array_keys(BibleText::open()->keyBy('key')->all()))]]);

        return BibleText::search($data['v'], $data['q']);
    }

    /** Which versions members may choose. At least one stays. */
    public function versions(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        if ($request->isMethod('get')) {
            return BibleText::all();
        }
        $on = $request->validate(['on' => 'required|array|min:1', 'on.*' => ['string', 'distinct', Rule::in(array_keys(config('bible.versions')))]], ['on.required' => __('Leave at least one switched on.')])['on'];
        Setting::updateOrCreate(['key' => 'bible_versions'], ['value' => ['on' => array_values($on)]]);
        AuditEntry::record('Changed the Bible versions', implode(', ', $on));

        return $this->done(__('Saved'));
    }

    // ---------- Reports ----------

    public function report(Request $request)
    {
        abort_unless($request->user()->may('bible'), 403);
        $rows = $this->rows();

        return ['rows' => $rows, 'weeks' => $this->bible->weeks(), 'all' => config('bible.all')];
    }

    public function person(Request $request, User $member)
    {
        abort_unless($request->user()->may('bible'), 403);
        $plan = BiblePlan::findOrFail($member->id);
        $reads = $this->bible->reads($member->id);

        return ['name' => $member->name, 'phone' => $member->phone, 'books' => $this->books()] + $this->bible->progress(collect([$plan]))[$member->id] + ['chapters' => $reads->keys(), 'streak' => $this->bible->streak($reads), 'weeks' => $this->bible->weeks($member->id)];
    }

    /** Those who have no calendar, or who are behind or stopped. Nobody is reminded twice in a week. */
    public function remind(Request $request)
    {
        abort_unless($request->user()->may('bible'), 403);
        $who = $request->validate(['who' => ['required', Rule::in(['none', 'late'])]])['who'];
        [$en, $sw] = $who === 'none' ? ['Read the whole Bible with KDTC. Start your reading calendar today.', 'Soma Biblia nzima pamoja na KDTC. Anza kalenda yako ya kusoma leo.'] : ['Your Bible reading is waiting. A few chapters today, and you go on.', 'Usomaji wako wa Biblia unakusubiri. Soma sura chache leo, uendelee.'];
        $told = Notice::where('text_sw', $sw)->where('created_at', '>', now()->subDays(7))->pluck('user_id');
        $ids = $this->rows()->whereIn('status', $who === 'none' ? ['none'] : ['behind', 'stopped'])->pluck('id')->diff($told)->reject(fn ($id) => $id === $request->user()->id);
        Notice::send($ids, $en, $sw, 'bible', 'bible');

        return $this->done($ids->isEmpty() ? __('Everyone was reminded this week.') : __(':count people were reminded.', ['count' => $ids->count()]));
    }

    public function csv(Request $request)
    {
        abort_unless($request->user()->may('bible'), 403);
        AuditEntry::record('Downloaded Bible reading report');
        $names = ['none' => 'Hana mpango', 'on_time' => 'Anaenda vizuri', 'behind' => 'Amechelewa', 'stopped' => 'Amesimama', 'finished' => 'Amemaliza'];

        return ExportController::csv('kdtc-usomaji-wa-biblia', ['Name', 'Phone', 'Status', 'Began', 'Chapters read', 'Old Testament', 'New Testament', 'Percent', 'Chapters left', 'Days behind', 'Chapters a day', 'Last read', 'Calendar ends', 'Expected to finish', 'Times finished'],
            $this->rows()->map(fn ($r) => [$r['name'], $r['phone'], $names[$r['status']], $r['since'] ?? '', $r['read'] ?? 0, $r['old'] ?? 0, $r['new'] ?? 0, $r['percent'] ?? 0, $r['left'] ?? config('bible.all'), max(0, $r['late'] ?? 0), $r['pace'] ?? '', $r['last_on'] ?? '', $r['ends_on'] ?? '', $r['expected_on'] ?? '', $r['times'] ?? 0]));
    }

    private function rows()
    {
        $progress = $this->bible->progress(BiblePlan::all());

        return User::active()->orderBy('name')->get(['id', 'name', 'phone', 'department_id', 'photo_version'])->map(fn (User $u) => $u->only(['id', 'name', 'phone', 'department_id']) + ($progress[$u->id] ?? ['status' => 'none']));
    }

    private function books(): array { return array_map(fn ($b) => ['sw' => $b[0], 'en' => $b[1], 'chapters' => $b[2]], config('bible.books')); }
}
