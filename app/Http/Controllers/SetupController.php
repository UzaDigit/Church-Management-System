<?php

namespace App\Http\Controllers;

use App\Support\Choices;
use App\Models\AuditEntry;
use App\Models\Centre;
use App\Models\Notice;
use App\Models\Department;
use App\Models\Fund;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Models\WeeklySession;
use App\Services\Meetings;
use App\Services\Records;
use App\Services\WeeklySchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Departments, funds, centres and the weekly timetable. Administrators only, except readNotices. */
class SetupController extends Controller
{
    /** What each kind is called, whether it can be closed, and the columns that show it is in use. */
    private const KINDS = [
        'funds' => ['model' => Fund::class, 'name' => 'name_sw', 'closes' => true, 'used' => ['contributions.fund_id', 'expenses.fund_id', 'projects.fund_id', 'pledges.fund_id']],
        'projects' => ['model' => Project::class, 'name' => 'name_sw', 'closes' => true, 'used' => ['expenses.project_id']],
        'centres' => ['model' => Centre::class, 'name' => 'name', 'closes' => true, 'used' => ['users.centre_id', 'study_classes.centre_id']],
        'departments' => ['model' => Department::class, 'name' => 'name_sw', 'closes' => false, 'used' => ['users.department_id', 'expenses.department_id', 'activities.department_id', 'tasks.department_id', 'budgets.department_id', 'budget_plans.department_id', 'assets.department_id', 'department_reports.department_id']],
    ];

    /** Closed: it can no longer be chosen, and everything already recorded with it stays. */
    public function switch(Request $request, string $kind, int $id)
    {
        abort_unless(self::KINDS[$kind]['closes'], 404);
        $row = self::KINDS[$kind]['model']::findOrFail($id);
        $on = $request->validate(['on' => 'required|boolean'])['on'];
        if (! $on && $kind === 'funds' && ! Fund::where('is_open', true)->whereKeyNot($id)->exists()) {
            abort(409, __('Keep at least one fund open, so that people can give.'));
        }
        $row->update(['is_open' => $on]);
        AuditEntry::record(($on ? 'Activated: ' : 'Suspended: ').config("records.$kind.en"), $row->{self::KINDS[$kind]['name']});

        return $this->done($on ? __('It is open again.') : __('Closed. What was recorded with it stays.'));
    }

    /** Only what was never used, for example one added by mistake. It goes to the bin for thirty days (All records). */
    public function remove(Records $records, string $kind, int $id)
    {
        $c = self::KINDS[$kind];
        $row = $c['model']::findOrFail($id);
        foreach ($c['used'] as $place) {
            [$table, $column] = explode('.', $place);
            abort_if(DB::table($table)->where($column, $id)->exists(), 409, $c['closes'] ? __('It is in use, so it cannot be deleted. Deactivate it instead.') : __('It is in use, so it cannot be deleted. Move its people and work to another one first.'));
        }
        abort_if($kind === 'funds' && Fund::count() === 1, 409, __('Keep at least one fund open, so that people can give.'));
        $records->delete($kind, $row, null);

        return $this->done(__('Deleted. You can put it back from the bin within 30 days.'));
    }

    public function saveDepartment(Request $request, ?Department $department = null)
    {
        $data = $this->names($request);
        $department?->exists ? $department->update($data) : Department::create($data);
        AuditEntry::record('Saved department', $data['name_sw']);

        return $this->done(__('Saved'));
    }

    public function saveFund(Request $request, ?Fund $fund = null)
    {
        $data = $this->names($request) + $request->validate(['goal' => 'nullable|integer|min:0|max:100000000000', 'is_open' => 'required|boolean', 'is_campaign' => 'required|boolean']);
        $data['goal'] ??= 0;
        if ($data['is_campaign'] && $data['goal'] < 1) {
            $this->refuse('goal', __('The fund on the public page needs a goal.'));
        }
        if (! $data['is_open'] && ! Fund::where('is_open', true)->whereKeyNot($fund?->id ?? 0)->exists()) {
            $this->refuse('is_open', __('Keep at least one fund open, so that people can give.'));
        }
        DB::transaction(function () use ($data, $fund) {
            if ($data['is_campaign']) {
                Fund::where('is_campaign', true)->update(['is_campaign' => false]);
            }
            $fund?->exists ? $fund->update($data) : Fund::create($data);
        });
        AuditEntry::record('Saved fund', $data['name_sw']);

        return $this->done(__('Saved'));
    }

    public function saveWeekly(Request $request, WeeklySchedule $schedule, ?WeeklySession $session = null)
    {
        $data = $request->validate(['weekday' => 'required|integer|between:0,6', 'topic_from' => 'nullable|integer|between:0,6|different:weekday', 'start_time' => 'required|date_format:H:i', 'title_sw' => 'required|string|max:120', 'title_en' => 'nullable|string|max:120', 'place_sw' => 'required|string|max:160', 'place_en' => 'nullable|string|max:160', 'meeting_url' => Meetings::RULE, 'about_sw' => ProgrammeController::ABOUT, 'about_en' => ProgrammeController::ABOUT] + ProgrammeController::RULES);
        $pictures = ProgrammeController::both($data);
        $files = $data;
        $data = array_diff_key(ProgrammeController::phone($data), array_flip(ProgrammeController::FILES));
        if (isset($data['topic_from'])) {
            $data['topic_from'] = (int) $data['topic_from'] === (int) $data['weekday'] ? null : (int) $data['topic_from'];
        }
        $data = ['weekday' => (int) $data['weekday'], 'title_en' => $data['title_en'] ?? $data['title_sw'], 'place_en' => $data['place_en'] ?? $data['place_sw']] + $data;
        $new = ! $session?->exists;
        if ($new) {
            $session = $schedule->add($data);
        } else {
            abort_if($session->removed, 404);
            $schedule->change($session, $data);
        }
        AuditEntry::record($new ? 'Added a weekly session' : 'Changed a weekly session', $session->title_sw);
        $moved = $session->wasChanged(['weekday', 'start_time']);
        ProgrammeController::keepBoth($session, 'weekly', $pictures, $files);
        if ($new || ($moved && $session->is_open)) {
            [$en, $sw] = [$this->when($session, 'en'), $this->when($session, 'sw')];
            Notice::send(User::active()->pluck('id'), ($new ? 'New weekly session: ' : 'Weekly session moved: ').$en, ($new ? 'Kipindi kipya cha kila wiki: ' : 'Kipindi cha kila wiki kimebadilika: ').$sw, 'activities', $new ? 'activity_new' : 'activity_cancelled');
        }

        return $this->done(__('Saved'));
    }

    /** On or off. Members are told, since the days come or go on their calendar. */
    public function switchWeekly(Request $request, WeeklySession $session, WeeklySchedule $schedule)
    {
        $on = $request->validate(['on' => 'required|boolean'])['on'];
        abort_if($session->removed, 404);
        abort_if($session->is_open === (bool) $on, 409, __('Already handled.'));
        $on ? $schedule->resume($session) : $schedule->pause($session);
        AuditEntry::record($on ? 'Activated a weekly session' : 'Deactivated a weekly session', $session->title_sw);
        [$en, $sw] = [$this->when($session, 'en'), $this->when($session, 'sw')];
        Notice::send(User::active()->pluck('id'), ($on ? 'Back on the calendar every week: ' : 'Not held for now: ').$en, ($on ? 'Kimerudi kwenye kalenda kila wiki: ' : 'Hakitafanyika kwa sasa: ').$sw, 'activities', $on ? 'activity_new' : 'activity_cancelled');

        return $this->done($on ? __('The event is on again') : __('The event is off'));
    }

    public function endWeekly(WeeklySession $session, WeeklySchedule $schedule)
    {
        abort_if($session->removed, 404);
        $was = $session->is_open;
        [$en, $sw] = [$this->when($session, 'en'), $this->when($session, 'sw')];
        $schedule->end($session);
        AuditEntry::record('Removed a weekly session', $session->title_sw);
        $was && Notice::send(User::active()->pluck('id'), 'Weekly session ended: '.$en, 'Kipindi cha kila wiki kimesitishwa: '.$sw, 'activities', 'activity_cancelled');

        return $this->done(__('Removed'));
    }

    private function when(WeeklySession $s, string $lang): string
    {
        $days = ['sw' => ['Jumapili', 'Jumatatu', 'Jumanne', 'Jumatano', 'Alhamisi', 'Ijumaa', 'Jumamosi'], 'en' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']];

        return $s->{'title_'.$lang}.', '.$days[$lang][$s->weekday].' '.$s->start_time;
    }

    /** The one-time gift that opens the calling result. Zero opens it to everyone. */
    public function callingGift(Request $request)
    {
        $data = $request->validate(['amount' => 'required|integer|min:0|max:10000000', 'fund_id' => ['nullable', 'required_unless:amount,0', Rule::exists('funds', 'id')->where('is_open', true)], 'how' => 'nullable|required_unless:amount,0|string|max:500']);
        Setting::updateOrCreate(['key' => 'calling'], ['value' => ['amount' => (int) $data['amount'], 'fund_id' => isset($data['fund_id']) ? (int) $data['fund_id'] : null, 'how' => $data['how'] ?? '']]);
        AuditEntry::record('Set the calling gift', 'TZS '.number_format($data['amount']));

        return $this->done(__('Saved'));
    }

    public function saveCentre(Request $request, ?Centre $centre = null)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'church' => 'nullable|string|max:160', 'region' => 'nullable|string|max:60', 'contact' => 'nullable|string|max:160', 'is_open' => 'required|boolean', 'leader_id' => ['nullable', Rule::exists('users', 'id')->where('status', 'active')]]);
        $before = $centre?->leader_id;
        $centre?->exists ? $centre->update($data) : $centre = Centre::create($data);
        if ($centre->leader_id && (int) $centre->leader_id !== (int) $before) {
            Notice::send((int) $centre->leader_id, "You were given the centre {$centre->name} to lead.", "Umepewa kuongoza kituo cha {$centre->name}.", 'my-centre', 'leadership');
        }
        AuditEntry::record('Saved centre', $data['name']);

        return $this->done(__('Saved'));
    }

    public function saveProject(Request $request, ?Project $project = null)
    {
        $data = $this->names($request) + $request->validate(['nature' => ['required', Rule::in(Choices::open('natures', $project?->nature))], 'fund_id' => 'required|exists:funds,id', 'budget' => 'nullable|integer|min:0|max:100000000000', 'starts_on' => 'nullable|date_format:Y-m-d', 'ends_on' => 'nullable|date_format:Y-m-d', 'is_open' => 'required|boolean']);
        $data['budget'] ??= 0;
        $project?->exists ? $project->update($data) : Project::create($data);
        AuditEntry::record('Saved project', $data['name_sw']);

        return $this->done(__('Saved'));
    }

    /** Any member: marks their own notices as read. */
    public function readNotices(Request $request)
    {
        // The one that was opened, or all of them when the person says so.
        $id = $request->validate(['id' => 'nullable|integer'])['id'] ?? null;
        Notice::where('user_id', $request->user()->id)->whereNull('read_at')->when($id, fn ($q) => $q->whereKey($id))->update(['read_at' => now()]);

        return $this->done();
    }

    private function names(Request $request): array
    {
        $data = $request->validate(['name_sw' => 'required|string|max:120', 'name_en' => 'nullable|string|max:120']);
        $data['name_en'] = $data['name_en'] ?? $data['name_sw'];

        return $data;
    }
}
