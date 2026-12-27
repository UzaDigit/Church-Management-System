<?php

namespace App\Http\Controllers;

use App\Support\Operating;
use App\Support\Choices;
use App\Models\Activity;
use App\Models\FollowUp;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Looking after members. Seen by administrators, the Welfare leader and assistants, and the person given the follow-up. */
class CareController extends Controller
{

    public function index(Request $request)
    {
        $me = $request->user();
        $manage = $me->managesCare();

        return [
            'follow_ups' => FollowUp::with(['user:id,name,phone', 'assignee:id,name'])->when(! $manage, fn ($q) => $q->where('assigned_to', $me->id))->when(! $me->isAdmin(), fn ($q) => $q->where('user_id', '!=', $me->id))   // one's own is for others to handle
                ->orderByRaw('done_on is not null')->latest('id')->limit(300)->get()
                ->map(fn (FollowUp $f) => $f->only(['id', 'reason', 'note', 'outcome', 'done_on', 'assigned_to']) + ['user_id' => $f->user_id, 'name' => $f->user->name, 'why_en' => $f->why('en'), 'why_sw' => $f->why('sw'), 'mine' => $f->assigned_to === $me->id,
                    // The contact goes to the one who was given it, and to nobody else.
                    'phone' => $f->assigned_to === $me->id ? $f->user->phone : null, 'assignee' => $f->assignee?->name, 'date' => $f->created_at->toDateString(), 'can_finish' => $manage || $f->assigned_to === $me->id]),
            'absent' => $manage ? $this->absent() : [],
            'people' => $manage ? User::active()->orderBy('name')->get(['id', 'name']) : [],
        ];
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->managesCare(), 403);
        $follow = FollowUp::create($request->validate(['user_id' => 'required|exists:users,id', 'reason' => ['required', Rule::in(Choices::open('care'))], 'note' => 'nullable|string|max:1000', 'assigned_to' => ['nullable', 'different:user_id', Rule::exists('users', 'id')->where('status', 'active')]], ['assigned_to.different' => __('A person cannot follow up themselves. Choose someone else.')]) + ['created_by' => $request->user()->id]);
        $follow->tellAssignee();

        return $this->done(__('Saved'));
    }

    /** Gives an open follow-up to someone, or to someone else. */
    public function assign(Request $request, FollowUp $follow)
    {
        abort_unless($request->user()->managesCare(), 403);
        abort_if($follow->done_on, 409, __('Already handled.'));
        $before = $follow->assigned_to;
        $follow->update($request->validate(['assigned_to' => ['required', 'integer', Rule::notIn([$follow->user_id]), Rule::exists('users', 'id')->where('status', 'active')]], ['assigned_to.not_in' => __('A person cannot follow up themselves. Choose someone else.')]));
        if ($follow->wasChanged('assigned_to')) {
            $follow->takeBackFrom($before);
            $follow->tellAssignee();
        }

        return $this->done(__('Saved'));
    }

    public function finish(Request $request, FollowUp $follow)
    {
        abort_unless($request->user()->managesCare() || $follow->assigned_to === $request->user()->id, 403);
        $follow->update($request->validate(['outcome' => 'required|string|max:1000']) + ['done_on' => now()->toDateString()]);

        return $this->done(__('Saved'));
    }

    /** Active members who missed the last three sessions where attendance was taken, and have no open follow-up. */
    private function absent()
    {
        $sessions = Activity::whereNotNull('weekly_session_id')->where('cancelled', false)->where('starts_on', '<=', now()->toDateString())
            ->whereHas('people', fn ($q) => $q->where('activity_user.attended', true))->orderByDesc('starts_on')->limit(Operating::get('missed_sessions'))->get(['id', 'starts_on']);
        if ($sessions->count() < Operating::get('missed_sessions')) {
            return [];
        }
        $present = DB::table('activity_user')->whereIn('activity_id', $sessions->pluck('id'))->where('attended', true)->distinct()->pluck('user_id');

        return User::active()->whereNotIn('id', $present)->whereNotIn('id', FollowUp::whereNull('done_on')->pluck('user_id'))
            ->where('joined_on', '<=', $sessions->last()->starts_on)->orderBy('name')->limit(200)->get(['id', 'name', 'phone']);
    }
}
