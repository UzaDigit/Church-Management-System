<?php

namespace App\Http\Controllers;

use App\Support\Operating;
use App\Support\Choices;
use App\Models\Activity;
use App\Models\FollowUp;
use App\Models\MemberDetail;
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
        // The contact is seen by administrators and by the one who was given the follow-up, and by nobody else.
        $contact = fn (FollowUp $f) => $me->isAdmin() || $f->assigned_to === $me->id;

        return [
            'follow_ups' => FollowUp::with(['user:id,name,phone,email', 'assignee:id,name'])->when(! $manage, fn ($q) => $q->where('assigned_to', $me->id))->when(! $me->isAdmin(), fn ($q) => $q->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $me->id)))   // one's own is for others to handle
                ->orderByRaw('done_on is not null')->latest('id')->limit(300)->get()
                ->map(fn (FollowUp $f) => $f->only(['id', 'reason', 'note', 'outcome', 'done_on', 'assigned_to', 'result', 'call_time', 'call_on', 'call_at']) + ['user_id' => $f->user_id, 'name' => $f->name(), 'guest' => ! $f->user_id, 'region' => $f->guest_region, 'why_en' => $f->why('en'), 'why_sw' => $f->why('sw'), 'mine' => $f->assigned_to === $me->id,
                    'phone' => $contact($f) ? $f->phone() : null, 'email' => $contact($f) ? $f->email() : null, 'assignee' => $f->assignee?->name, 'date' => $f->created_at->toDateString(), 'can_finish' => $manage || $f->assigned_to === $me->id]),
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
        $about = $follow->reason === 'salvation';   // its result goes to the salvation report
        abort_if($follow->done_on && ! $about, 409, __('Already handled.'));
        $data = $request->validate(['outcome' => [$about ? 'nullable' : 'required', 'string', 'max:1000']] + ($about ? ['result' => ['required', Rule::in(array_keys(FollowUp::RESULTS))]] : []), ['result.required' => __('Choose the result.')]);
        DB::transaction(function () use ($follow, $data) {
            $follow->update($data + ['done_on' => $follow->done_on ?? now()->toDateString()]);
            if ($follow->user_id && in_array($follow->result, ['saved', 'already'], true) && MemberDetail::where('user_id', $follow->user_id)->value('saved') !== 'yes') {
                MemberDetail::updateOrCreate(['user_id' => $follow->user_id], ['saved' => 'yes', 'saved_when' => $follow->result === 'saved' ? substr((string) $follow->done_on, 0, 7) : null, 'saved_ready' => null]);
            }
        });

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

        $told = DB::table('absences')->whereIn('activity_id', $sessions->pluck('id'))->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');

        return User::active()->whereNotIn('id', $present)->whereNotIn('id', FollowUp::whereNull('done_on')->whereNotNull('user_id')->pluck('user_id'))
            ->where('joined_on', '<=', $sessions->last()->starts_on)->orderBy('name')->limit(200)->get(['id', 'name', 'phone'])
            ->map(fn ($u) => $u->only(['id', 'name', 'phone']) + ['told' => (int) ($told[$u->id] ?? 0)]);
    }
}
