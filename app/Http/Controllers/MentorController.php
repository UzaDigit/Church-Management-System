<?php

namespace App\Http\Controllers;

use App\Models\MemberDetail;
use App\Models\MentorMeeting;
use App\Models\Mentorship;
use App\Models\Notice;
use App\Models\User;
use App\Services\Chat;
use App\Support\Operating;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * One-to-one discipleship. The two people see each other's phone and every meeting. Those who manage care give mentors and see who has nobody, who went quiet
 * and who disciples whom; they see the days and topics of the meetings, never the prayer points.
 */
class MentorController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user();
        $mine = Mentorship::with(['mentor', 'meetings'])->where('disciple_id', $me->id)->whereNull('ended_on')->latest('id')->first();

        return [
            'mentor' => $mine?->mentor_id ? $this->pair($mine, $mine->mentor) : null,
            'asked' => (bool) ($mine && ! $mine->mentor_id),
            'disciples' => Mentorship::with(['disciple', 'meetings'])->running()->where('mentor_id', $me->id)->orderBy('id')->get()->map(fn ($m) => $this->pair($m, $m->disciple) + ['quiet' => $m->isQuiet($m->meetings->first()?->met_on)]),
            'past' => Mentorship::with(['disciple:id,name'])->where('mentor_id', $me->id)->whereNotNull('ended_on')->latest('ended_on')->limit(30)->get()->map(fn ($m) => $m->only(['id', 'started_on', 'ended_on', 'ended_why']) + ['name' => $m->disciple->name]),
        ];
    }

    private function pair(Mentorship $m, User $other): array
    {
        return $m->only(['id', 'started_on', 'next_on', 'next_step']) + $other->only(['name', 'phone']) + ['young' => Chat::isYoung($other), 'photo' => $other->photo_version ? "/photos/members/{$other->id}?v={$other->photo_version}" : null,
            'meetings' => $m->meetings->take(60)->map(fn ($x) => $x->only(['id', 'met_on', 'way', 'topic', 'prayer', 'next_step']))->values()];
    }

    /** For those who give mentors. */
    public function all(Request $request)
    {
        abort_unless($request->user()->managesCare(), 403);
        $users = User::active()->orderBy('name')->get(['id', 'name', 'role', 'status', 'completed_on', 'joined_on']);
        $about = MemberDetail::whereIn('user_id', $users->pluck('id'))->get(['user_id', 'gender', 'age_group', 'saved_when'])->keyBy('user_id');
        $rows = Mentorship::with(['mentor:id,name', 'disciple:id,name', 'meetings'])->running()->get();
        $by = $rows->groupBy('mentor_id');
        $has = $rows->pluck('disciple_id');
        $waiting = Mentorship::waiting()->pluck('created_at', 'disciple_id');
        // Saved in the last year, by what they told KDTC: they come first.
        $since = now()->subYear()->format('Y-m');

        return [
            'quiet_days' => Operating::get('mentor_quiet'),
            'people' => $users->map(fn ($u) => $u->only(['id', 'name']) + ['gender' => $about[$u->id]->gender ?? null, 'young' => ($about[$u->id]->age_group ?? null) === 'u18', 'disciples' => count($by[$u->id] ?? [])]),
            'pairs' => $rows->map(fn ($m) => $m->only(['id', 'mentor_id', 'disciple_id', 'started_on', 'next_on']) + ['mentor' => $m->mentor->name, 'disciple' => $m->disciple->name, 'count' => $m->meetings->count(), 'last_on' => $last = $m->meetings->first()?->met_on, 'topics' => $m->meetings->take(5)->map(fn ($x) => $x->only(['met_on', 'topic', 'way']))->values(), 'quiet' => $m->isQuiet($last)])->values(),
            'alone' => $users->whereNotIn('id', $has)->map(fn ($u) => $u->only(['id', 'name']) + ['asked_on' => isset($waiting[$u->id]) ? $waiting[$u->id]->toDateString() : null, 'new' => ($about[$u->id]->saved_when ?? '') >= $since, 'leads' => $u->role !== 'member', 'disciples' => count($by[$u->id] ?? [])])
                ->sortBy(fn ($u) => [$u['asked_on'] ? 0 : 1, $u['new'] ? 0 : 1, $u['leads'] ? 1 : 0, $u['name']])->values(),
            'ended' => Mentorship::with(['mentor:id,name', 'disciple:id,name'])->whereNotNull('ended_on')->latest('ended_on')->limit(40)->get()->map(fn ($m) => $m->only(['id', 'ended_on', 'ended_why']) + ['mentor' => $m->mentor?->name, 'disciple' => $m->disciple->name]),
        ];
    }

    /** A member asks for someone to walk with, or takes the request back. */
    public function ask(Request $request)
    {
        $me = $request->user();
        $waiting = Mentorship::waiting()->where('disciple_id', $me->id);
        if (! $request->validate(['on' => 'required|boolean'])['on']) {
            $waiting->delete();

            return $this->done(__('Saved'));
        }
        abort_if(Mentorship::running()->where('disciple_id', $me->id)->exists(), 409, __('You already have a mentor.'));
        if (! $waiting->exists()) {
            Mentorship::create(['disciple_id' => $me->id, 'created_by' => $me->id]);
            Notice::send(self::office(), $me->name.' asks for someone to disciple them.', $me->name.' anaomba mtu wa kumlea kiroho.', 'mentors', 'mentor');
        }

        return $this->done(__('Your request was sent. KDTC will choose someone to walk with you.'));
    }

    /** Administrators, the care category, and the leaders of the welfare department. */
    public static function office(): array
    {
        return [...User::office('care'), ...User::active()->whereIn('position', ['leader', 'assistant'])->whereHas('department', fn ($q) => $q->where('kind', 'welfare'))->pluck('id')];
    }

    /** Gives a disciple to a mentor. If there was another one, that walk ends and its story stays. */
    public function store(Request $request)
    {
        abort_unless($request->user()->managesCare(), 403);
        $active = Rule::exists('users', 'id')->where('status', 'active');
        $data = $request->validate(['disciple_id' => ['required', 'integer', $active], 'mentor_id' => ['required', 'integer', 'different:disciple_id', $active]], ['mentor_id.different' => __('A person cannot disciple themselves. Choose someone else.')]);
        for ($up = $data['mentor_id'], $i = 0; $up && $i < 100; $i++) {
            $up = Mentorship::running()->where('disciple_id', $up)->value('mentor_id');
            if ($up === (int) $data['disciple_id']) {
                $this->refuse('mentor_id', __('This person is being discipled by the one you chose as the disciple. Choose someone else.'));
            }
        }
        $now = Mentorship::with('mentor')->whereNull('ended_on')->where('disciple_id', $data['disciple_id'])->first();
        if ($now?->mentor_id === (int) $data['mentor_id']) {
            $this->refuse('mentor_id', __('They already walk together.'));
        }
        $new = DB::transaction(function () use ($now, $data, $request) {
            $start = ['mentor_id' => $data['mentor_id'], 'started_on' => now()->toDateString(), 'created_by' => $request->user()->id];
            if ($now && ! $now->mentor_id) {
                return tap($now)->update($start);
            }
            $now?->update(['ended_on' => now()->toDateString(), 'ended_why' => 'changed']);

            return Mentorship::create($start + ['disciple_id' => $data['disciple_id']]);
        });
        if ($now && $now->id !== $new->id) {
            Notice::send($now->mentor_id, "{$new->disciple->name} was given to another mentor. Thank you for walking with them.", "{$new->disciple->name} amepewa mlezi mwingine. Asante kwa kutembea naye.", 'discipleship', 'mentor', self: true);
        }
        $new->load('mentor', 'disciple');
        Notice::send($new->mentor_id, "You were given {$new->disciple->name} to disciple. Phone: {$new->disciple->phone}. Call them and choose your first day.", "Umepewa {$new->disciple->name} umlee kiroho. Simu: {$new->disciple->phone}. Mpigie mpange siku ya kwanza.", 'discipleship', 'mentor', self: true);
        Notice::send($new->disciple_id, "{$new->mentor->name} will walk with you in discipleship. Phone: {$new->mentor->phone}.", "{$new->mentor->name} atatembea nawe kiroho kama mlezi wako. Simu: {$new->mentor->phone}.", 'discipleship', 'mentor', self: true);

        return $this->done(__('Saved'));
    }

    public function end(Request $request, Mentorship $mentorship)
    {
        abort_unless($request->user()->managesCare() || $mentorship->mentor_id === $request->user()->id, 403);
        abort_if($mentorship->ended_on, 409, __('Already handled.'));
        $mentorship->update(['ended_on' => now()->toDateString(), 'ended_why' => $request->validate(['why' => ['required', Rule::in(array_keys(Mentorship::ENDS))]])['why']]);
        [$en, $sw] = Mentorship::ENDS[$mentorship->ended_why];
        $name = $mentorship->disciple->name;
        Notice::send(self::office(), "The discipleship of $name has ended: $en", "Ulezi wa $name umefika mwisho: $sw", 'mentors', 'mentor');

        return $this->done(__('Saved'));
    }

    /** What they did when they met, and when they meet next. Only the mentor writes. */
    public function meeting(Request $request, Mentorship $mentorship, ?MentorMeeting $meeting = null)
    {
        $this->own($request, $mentorship, $meeting);
        $data = $request->validate(['met_on' => 'required|date_format:Y-m-d|before_or_equal:today|after:2020-01-01', 'way' => ['required', Rule::in(Mentorship::WAYS)], 'topic' => 'required|string|max:190', 'prayer' => 'nullable|string|max:1500', 'next_step' => 'nullable|string|max:300']);
        $next = $request->validate(['next_on' => 'nullable|date_format:Y-m-d|after_or_equal:today']);
        DB::transaction(function () use ($mentorship, $meeting, $data, $next) {
            $meeting?->exists ? $meeting->update($data) : $mentorship->meetings()->create($data);
            $last = $mentorship->meetings()->first();
            $mentorship->update(['next_step' => $last->next_step, 'next_on' => $next['next_on'] ?? null, 'reminded_on' => null]);
        });

        return $this->done(__('Saved'));
    }

    public function plan(Request $request, Mentorship $mentorship)
    {
        $this->own($request, $mentorship);
        $mentorship->update($request->validate(['next_on' => 'nullable|date_format:Y-m-d|after_or_equal:today']) + ['next_on' => null, 'reminded_on' => null]);
        if ($mentorship->next_on) {
            $day = date('d/m/Y', strtotime($mentorship->next_on));
            Notice::send($mentorship->disciple_id, "You will meet {$mentorship->mentor->name} on $day.", "Utakutana na {$mentorship->mentor->name} tarehe $day.", 'discipleship', 'mentor');
        }

        return $this->done(__('Saved'));
    }

    public function forget(Request $request, Mentorship $mentorship, MentorMeeting $meeting)
    {
        $this->own($request, $mentorship, $meeting);
        $meeting->delete();

        return $this->done(__('Removed'));
    }

    private function own(Request $request, Mentorship $mentorship, ?MentorMeeting $meeting = null): void
    {
        abort_unless($mentorship->mentor_id === $request->user()->id && (! $meeting?->exists || $meeting->mentorship_id === $mentorship->id), 403);
        abort_if($mentorship->ended_on, 409, __('Already handled.'));
    }
}
