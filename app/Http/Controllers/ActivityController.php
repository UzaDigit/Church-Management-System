<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use App\Models\Notice;
use App\Services\Meetings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ActivityController extends Controller
{
    private const NOT_COLUMNS = ['title', 'title_en', 'details', 'details_en', 'about', 'about_en', 'repeat_until', ...ProgrammeController::FILES];

    public function store(Request $request)
    {
        $data = $this->check($request);
        $pictures = ProgrammeController::both($data);
        $until = $data['repeat_until'] ?? null;
        $row = $this->shared($this->words($data) + collect($data)->except(self::NOT_COLUMNS)->all());
        $activity = DB::transaction(function () use ($row, $until) {
            $first = Activity::create($row);
            // Every week until a date: each is an event of its own day, which can be changed or removed alone. They share the words and pictures of the first.
            if ($until) {
                $first->update(['series' => $first->id]);
                $plain = array_diff_key($row, ['about_sw' => 1, 'about_en' => 1, 'coordinator' => 1, 'coordinator_phone' => 1]);
                for ($day = Carbon::parse($first->starts_on)->addWeek(); $day->toDateString() <= $until; $day->addWeek()) {
                    Activity::create(['starts_on' => $day->toDateString(), 'series' => $first->id, 'topic' => $first->topic ?? "event-$first->id"] + $plain);
                }
            }

            return $first;
        });
        ProgrammeController::keepBoth($activity, 'activity', $pictures, []);
        if ($activity->starts_on >= now()->toDateString()) {
            [$en, $sw] = $until ? [', every week until '.date('d/m/Y', strtotime($until)), ', kila wiki hadi '.date('d/m/Y', strtotime($until))] : ['', ''];
            Notice::send(User::active()->pluck('id'), 'New event: '.$activity->title_en.', '.$this->day($activity).$en, 'Tukio jipya: '.$activity->title_sw.', '.$this->day($activity).$sw, 'activities', 'activity_new');
        }

        return $this->done(__('Activity added'));
    }

    /** Everything of the day whose topic is shared, to fill the form with: words, coordinator and pictures. */
    public function topic(Request $request, string $topic)
    {
        abort_unless($request->user()->may('activities') || $request->user()->may('activities_all'), 403);

        return collect(ProgrammeController::repeated($topic) ?? abort(404))->only(['about_sw', 'about_en', 'coordinator', 'coordinator_phone', 'picture_sw', 'picture_en']);
    }

    /** What is the same as on the first day is not written again, so a correction there reaches this day too. */
    private function shared(array $row): array
    {
        $of = ($row['topic'] ?? null) ? ProgrammeController::repeated($row['topic']) : null;
        foreach ($of ? ['about_sw', 'about_en', 'coordinator', 'coordinator_phone'] : [] as $k) {
            if (array_key_exists($k, $row) && $row[$k] === ($of[$k] ?? null)) {
                $row[$k] = null;
            }
        }

        return $row;
    }

    /** Title, short words and description in both languages. English left empty is the same as Swahili. Only what was sent. */
    private function words(array $data): array
    {
        $row = [];
        foreach (['title', 'details', 'about'] as $f) {
            if (array_key_exists($f, $data) || array_key_exists($f.'_en', $data)) {
                $sw = $data[$f] ?? $data[$f.'_en'] ?? null;
                $row += [$f.'_sw' => $sw, $f.'_en' => $data[$f.'_en'] ?? $sw];
            }
        }

        return $row;
    }

    public function update(Request $request, Activity $activity)
    {
        abort_if($activity->cancelled, 404);
        abort_unless($request->user()->managesActivitiesOf($activity->department_id), 403);
        $data = $this->check($request);
        $pictures = ProgrammeController::both($data);
        // A weekly session keeps its day; otherwise the schedule would create it there again.
        $row = collect($data)->except([...self::NOT_COLUMNS, ...($activity->weekly_session_id ? ['starts_on', 'ends_on', 'month_only'] : [])])->all();
        if (array_key_exists('title_en', $data)) {
            $row += $this->words($data);
        } else {
            // One language only was sent. Text left as it was keeps its translation.
            foreach (array_filter(['title', 'details', 'about'], fn ($f) => $f !== 'about' || array_key_exists('about', $data)) as $field) {
                $text = $data[$field] ?? null;
                if (! in_array($text, [$activity->{$field.'_sw'}, $activity->{$field.'_en'}], true)) {
                    // A description written in both languages: only the one being read is changed.
                    $row += $field === 'about' && $text !== null && $activity->about_sw !== $activity->about_en ? ['about_'.app()->getLocale() => $text] : [$field.'_sw' => $text, $field.'_en' => $text];
                }
            }
        }
        $row = $this->shared($row);
        $was = $activity->only(['title_sw', 'title_en']);
        $activity->update($row);
        // The same topic on a later day keeps the same name.
        if ($was !== $activity->only(['title_sw', 'title_en'])) {
            Activity::where('topic', "event-$activity->id")->where($was)->where('starts_on', '>=', now()->toDateString())->update($activity->only(['title_sw', 'title_en']));
        }
        $moved = $activity->wasChanged(['starts_on', 'start_time', 'month_only']);
        ProgrammeController::keepBoth($activity, 'activity', $pictures, $data);
        if ($moved && $activity->starts_on >= now()->toDateString()) {
            Notice::send($this->coming($activity), 'Date or time changed: '.$activity->title_en.', now '.$this->day($activity), 'Tarehe au saa imebadilika: '.$activity->title_sw.', sasa '.$this->day($activity), 'activities', 'activity_cancelled');
        }

        return $this->done(__('Saved'));
    }

    /** Those who said they will come, and those who serve. */
    private function coming(Activity $activity) { return $activity->people()->wherePivot('going', true)->pluck('users.id')->merge(\App\Models\Duty::where('activity_id', $activity->id)->pluck('user_id'))->unique(); }

    private function day(Activity $a): string
    {
        return $a->month_only ? date('m/Y', strtotime($a->starts_on)) : date('d/m/Y', strtotime($a->starts_on)).($a->start_time ? ' '.substr($a->start_time, 0, 5) : '');
    }

    private function check(Request $request): array
    {
        $data = $request->validate(['title' => 'required|string|max:190', 'title_en' => 'nullable|string|max:190', 'details_en' => 'nullable|string|max:2000', 'about_en' => ProgrammeController::ABOUT,
            'study_class_id' => 'nullable|integer|exists:study_classes,id', 'topic' => ['nullable', 'regex:/^(event|class)-\d{1,9}$/'], 'repeat_until' => ['nullable', 'prohibited_if:month_only,true,1', 'date_format:Y-m-d', 'after:starts_on', 'before_or_equal:'.Carbon::parse($request->date('starts_on') ?? now())->addYear()->toDateString()], 'details' => 'nullable|string|max:2000', 'starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'nullable|date_format:Y-m-d|after_or_equal:starts_on',
            'month_only' => 'boolean', 'start_time' => 'nullable|required_with:meeting_url|date_format:H:i', 'meeting_url' => Meetings::RULE, 'department_id' => 'required|integer|exists:departments,id', 'is_public' => 'boolean', 'about' => ProgrammeController::ABOUT] + ProgrammeController::RULES);
        $data = ProgrammeController::phone($data);
        abort_unless($request->user()->managesActivitiesOf((int) $data['department_id']), 403);
        // The same topic again: if that day itself took its topic from another, both point to the first.
        if (preg_match('/^event-(\d+)$/', $data['topic'] ?? '', $m)) {
            $data['topic'] = Activity::find($m[1])?->topic ?? (Activity::whereKey($m[1])->exists() ? $data['topic'] : null);
        }
        if ($data['month_only'] ?? false) {
            $data = ['starts_on' => substr($data['starts_on'], 0, 7).'-01', 'ends_on' => null, 'start_time' => null, 'meeting_url' => null] + $data;
        } elseif (($data['ends_on'] ?? null) === $data['starts_on']) {
            $data['ends_on'] = null;
        }

        return $data;
    }

    public function destroy(Request $request, Activity $activity)
    {
        abort_unless($request->user()->managesActivitiesOf($activity->department_id), 403);
        // Cancelled, not deleted, so attendance and history stay. With following: the later days of those made together go too.
        $rest = $request->boolean('following') && $activity->series ? Activity::where('series', $activity->series)->where('starts_on', '>', $activity->starts_on)->where('cancelled', false)->get() : collect();
        $activity->update(['cancelled' => true]);
        Activity::whereIn('id', $rest->pluck('id'))->update(['cancelled' => true]);
        if (($activity->ends_on ?? $activity->starts_on) >= now()->toDateString()) {
            [$en, $sw] = $rest->isEmpty() ? ['', ''] : [' and the days after it', ' na siku zinazofuata'];
            Notice::send($rest->reduce(fn ($all, $a) => $all->merge($this->coming($a)), $this->coming($activity))->unique(), 'Event cancelled: '.$activity->title_en.', '.$this->day($activity).$en, 'Tukio limefutwa: '.$activity->title_sw.', '.$this->day($activity).$sw, 'activities', 'activity_cancelled');
        }

        return $this->done(__('Removed'));
    }

    public function going(Request $request, Activity $activity)
    {
        abort_if($activity->cancelled, 404);
        abort_if(! $activity->month_only && ($activity->ends_on ?? $activity->starts_on) < now()->toDateString(), 409, __('This event has already passed.'));
        $going = $request->validate(['going' => 'required|boolean'])['going'];
        $activity->people()->syncWithoutDetaching([$request->user()->id => ['going' => $going]]);
        // Whoever had said no and now says yes: the leaders are told by the same way.
        if ($going && $said = \App\Models\Absence::where(['user_id' => $request->user()->id, 'activity_id' => $activity->id])->first()) {
            return app(AbsenceController::class)->destroy($request, $said);
        }

        return $this->done($going ? __('Your name is on the attendance list') : __('Your name was taken off the list'));
    }

    public function attendance(Request $request, Activity $activity)
    {
        abort_unless($request->user()->managesActivitiesOf($activity->department_id) && ! $activity->month_only, 403);
        $ids = User::active()->whereIn('id', $request->validate(['ids' => 'present|array|max:5000', 'ids.*' => 'integer'])['ids'])->pluck('id');
        DB::transaction(function () use ($activity, $ids) {
            DB::table('activity_user')->where('activity_id', $activity->id)->update(['attended' => false]);
            $activity->people()->syncWithoutDetaching($ids->mapWithKeys(fn ($id) => [$id => ['attended' => true]])->all());
        });

        return $this->done(__('Attendance saved'));
    }
}
