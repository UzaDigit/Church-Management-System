<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\CallingAssessment;
use App\Models\Duty;
use App\Models\Notice;
use App\Models\User;
use App\Support\Choices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The serving roster: who preaches, leads worship, ushers and so on at each event. Whoever manages the event gives the duties; the person says yes or no. */
class DutyController extends Controller
{
    private const DAYS = 60;

    public function index(Request $request)
    {
        $me = $request->user();
        $events = Activity::where('cancelled', false)->where('month_only', false)->whereBetween('starts_on', [now()->toDateString(), now()->addDays(self::DAYS)->toDateString()])->orderBy('starts_on')->orderBy('start_time')->get();
        $duties = Duty::with('user:id,name')->whereIn('activity_id', $events->pluck('id'))->orderBy('id')->get()->groupBy('activity_id');
        $manage = $events->contains(fn ($a) => $me->managesActivitiesOf($a->department_id));

        $first = Activity::where('cancelled', false)->whereIn('id', Duty::select('activity_id'))->min('starts_on');   // from then on there is a roster to copy

        return [
            'events' => $events->map(fn (Activity $a) => $a->only(['id', 'title_sw', 'title_en', 'starts_on', 'start_time', 'details_sw', 'details_en']) + ['weekly' => $first !== null && $a->starts_on > $first, 'can_manage' => $can = $me->managesActivitiesOf($a->department_id),
                'duties' => ($duties[$a->id] ?? collect())->map(fn (Duty $d) => $d->only(['id', 'role', 'user_id', 'answer']) + ['name' => $d->user->name, 'mine' => $d->user_id === $me->id] + ($can || $d->user_id === $me->id ? $d->only(['note', 'reason']) : []))->values()]),
            'people' => $manage ? $this->people($me) : [],
        ];
    }

    /** With how often each served in the last sixty days, and, for those who may see it, the first gift from the calling discovery. */
    private function people(User $me)
    {
        $users = User::active()->orderBy('name')->get(['id', 'name', 'department_id']);
        $times = Duty::where(fn ($q) => $q->whereNull('answer')->orWhere('answer', 'yes'))->whereHas('activity', fn ($q) => $q->where('cancelled', false)->whereBetween('starts_on', [now()->subDays(self::DAYS)->toDateString(), now()->toDateString()]))->groupBy('user_id')->selectRaw('user_id, count(*) as n')->pluck('n', 'user_id');
        $gifts = $me->seesGiftings() ? CallingAssessment::whereIn('user_id', $users->when(! $me->may('giftings_all'), fn ($u) => $u->where('department_id', $me->department_id))->pluck('id'))->orderBy('completed_at')->orderBy('id')->pluck('top_primary', 'user_id') : collect();

        return $users->map(fn ($u) => $u->only(['id', 'name']) + ['times' => (int) ($times[$u->id] ?? 0), 'gift' => isset($gifts[$u->id]) ? config("calling.categories.{$gifts[$u->id]}.title") : null]);
    }

    public function store(Request $request, Activity $activity)
    {
        $this->may($request, $activity);
        $data = $request->validate(['role' => ['required', Rule::in(Choices::open('duties'))], 'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('status', 'active')], 'note' => 'nullable|string|max:200']);
        if (Duty::where(['activity_id' => $activity->id, 'role' => $data['role'], 'user_id' => $data['user_id']])->exists()) {
            $this->refuse('user_id', __('This person already has this duty.'));
        }
        $this->tell(Duty::create($data + ['activity_id' => $activity->id, 'created_by' => $request->user()->id]));

        return $this->done(__('Saved'));
    }

    private function tell(Duty $d): void
    {
        [$en, $sw] = $d->words();
        Notice::send($d->user_id, "You were asked to serve: $en. Say whether you can.", "Umepangiwa kuhudumu: $sw. Jibu kama utaweza.", 'roster', 'duty', self: true);
    }

    /** The same people as the last time there was a roster: of the same weekly event in older records, otherwise of the event before this one. Those who are there already stay. */
    public function copy(Request $request, Activity $activity)
    {
        $this->may($request, $activity);
        $last = Activity::where('starts_on', '<', $activity->starts_on)->where('cancelled', false)->when($activity->weekly_session_id, fn ($q, $id) => $q->where('weekly_session_id', $id))->whereIn('id', Duty::select('activity_id'))->orderByDesc('starts_on')->first();
        abort_unless($last, 409, __('There is no earlier roster of this event to copy.'));
        $here = Duty::where('activity_id', $activity->id)->get()->map(fn ($d) => "$d->role-$d->user_id");
        $new = Duty::with('user')->where('activity_id', $last->id)->get()->filter(fn ($d) => $d->user->isActive() && in_array($d->role, Choices::open('duties'), true) && ! $here->contains("$d->role-$d->user_id"));
        DB::transaction(fn () => $new->each(fn ($d) => $this->tell(Duty::create($d->only(['role', 'user_id', 'note']) + ['activity_id' => $activity->id, 'created_by' => $request->user()->id]))));

        return $this->done(__('Copied. Everyone was told and can answer.'));
    }

    public function answer(Request $request, Duty $duty)
    {
        abort_unless($duty->user_id === $request->user()->id, 403);
        abort_if($duty->activity->cancelled || $duty->activity->starts_on < now()->toDateString(), 409, __('This event has already passed.'));
        $data = $request->validate(['yes' => 'required|boolean', 'reason' => 'nullable|string|max:200']);
        $before = $duty->answer;
        $duty->update(['answer' => $data['yes'] ? 'yes' : 'no', 'reason' => $data['yes'] ? null : $data['reason'] ?? null]);
        if (! $data['yes'] && $before !== 'no') {
            [$en, $sw] = $duty->words();
            $why = $duty->reason ? " ($duty->reason)" : '';
            Notice::send([$duty->created_by ?? 0, ...($duty->created_by ? [] : User::office('activities_all'))], "{$duty->user->name} cannot serve: $en$why. Choose someone else.", "{$duty->user->name} hataweza kuhudumu: $sw$why. Chagua mtu mwingine.", 'roster', 'duty');
        }

        return $this->done($data['yes'] ? __('Thank you. We count on you.') : __('Thank you for telling us in time.'));
    }

    public function destroy(Request $request, Duty $duty)
    {
        $this->may($request, $duty->activity);
        [$en, $sw] = $duty->words();
        $duty->delete();
        $duty->answer !== 'no' && Notice::send($duty->user_id, "You no longer have this duty: $en.", "Huna tena zamu hii: $sw.", 'roster', 'duty');

        return $this->done(__('Removed'));
    }

    private function may(Request $request, Activity $activity): void
    {
        abort_unless($request->user()->managesActivitiesOf($activity->department_id), 403);
        abort_if($activity->cancelled || $activity->month_only || $activity->starts_on < now()->toDateString(), 409, __('This event has already passed.'));
    }
}
