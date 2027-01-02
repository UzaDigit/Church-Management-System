<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use App\Models\Notice;
use App\Services\Meetings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActivityController extends Controller
{
    public function store(Request $request)
    {
        $data = $this->check($request);
        $pictures = ProgrammeController::both($data);
        $activity = Activity::create(['title_sw' => $data['title'], 'title_en' => $data['title_en'] ?? $data['title'], 'details_sw' => $data['details'] ?? null, 'details_en' => $data['details'] ?? null, 'about_sw' => $data['about'] ?? null, 'about_en' => $data['about'] ?? null]
            + collect($data)->except(['title', 'title_en', 'details', 'about', 'topic_of', ...ProgrammeController::FILES])->all());
        ProgrammeController::keepBoth($activity, 'activity', $pictures, []);
        if ($activity->starts_on >= now()->toDateString()) {
            Notice::send(User::active()->pluck('id'), 'New event: '.$activity->title_en.', '.$this->day($activity), 'Tukio jipya: '.$activity->title_sw.', '.$this->day($activity), 'activities', 'activity_new');
        }

        return $this->done(__('Activity added'));
    }

    public function update(Request $request, Activity $activity)
    {
        abort_if($activity->cancelled, 404);
        abort_unless($request->user()->managesActivitiesOf($activity->department_id), 403);
        $data = $this->check($request);
        $pictures = ProgrammeController::both($data);
        // An event that repeats the topic of another day: only a topic of its own is written here (Topics writes the others).
        $follows = $activity->weeklySession?->topic_from !== null;
        $own = ! $follows || ($data['topic_of'] ?? null) === 'own' || ! array_key_exists('topic_of', $data);
        if ($follows && $own && $data['title'] !== $activity->title_sw && $data['title'] !== $activity->title_en) {
            $data['topic_of'] = 'own';
        }
        // A weekly session keeps its day; otherwise the schedule would create it there again.
        $row = collect($data)->except(['title', 'title_en', 'details', 'about', ...($follows ? [] : ['topic_of']), ...ProgrammeController::FILES, ...($activity->weekly_session_id ? ['starts_on', 'ends_on', 'month_only'] : [])])->all();
        // Text left as it was keeps its translation.
        foreach (array_filter(['title', 'details', 'about'], fn ($f) => ($f !== 'about' || array_key_exists('about', $data)) && ($own || $f === 'details')) as $field) {
            $text = $data[$field] ?? null;
            if (! in_array($text, [$activity->{$field.'_sw'}, $activity->{$field.'_en'}], true)) {
                // A description written in both languages: only the one being read is changed.
                $row += $field === 'about' && $text !== null && $activity->about_sw !== $activity->about_en ? ['about_'.app()->getLocale() => $text] : [$field.'_sw' => $text, $field.'_en' => $text];
            }
        }
        // Back from a topic of its own: the name of the event first, and then Topics puts the other topic in.
        if (! $own && $activity->topic === null) {
            $row = $activity->weeklySession->only(['title_sw', 'title_en']) + $row;
        }
        // Both names were on the form.
        if ($own && array_key_exists('title_en', $data)) {
            $row = ['title_sw' => $data['title'], 'title_en' => $data['title_en'] ?? $data['title']] + $row;
        }
        $activity->update($row);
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
        $data = $request->validate(['title' => 'required|string|max:190', 'title_en' => 'nullable|string|max:190', 'topic_of' => ['nullable', 'regex:/^(own|(event|class)-\d{1,9})$/'], 'details' => 'nullable|string|max:2000', 'starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'nullable|date_format:Y-m-d|after_or_equal:starts_on',
            'month_only' => 'boolean', 'start_time' => 'nullable|required_with:meeting_url|date_format:H:i', 'meeting_url' => Meetings::RULE, 'department_id' => 'required|integer|exists:departments,id', 'is_public' => 'boolean', 'about' => ProgrammeController::ABOUT] + ProgrammeController::RULES);
        $data = ProgrammeController::phone($data);
        abort_unless($request->user()->managesActivitiesOf((int) $data['department_id']), 403);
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
        // Cancelled, not deleted, so the weekly schedule does not create it again.
        $activity->update(['cancelled' => true]);
        if (($activity->ends_on ?? $activity->starts_on) >= now()->toDateString()) {
            Notice::send($this->coming($activity), 'Event cancelled: '.$activity->title_en.', '.$this->day($activity), 'Tukio limefutwa: '.$activity->title_sw.', '.$this->day($activity), 'activities', 'activity_cancelled');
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
