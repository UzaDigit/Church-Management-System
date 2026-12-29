<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\HomeGroup;
use App\Models\HomeGroupMeeting;
use App\Models\HomeGroupPlan;
use App\Models\Notice;
use App\Models\User;
use App\Services\Chat;
use App\Services\HomeGroups;
use App\Support\Operating;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Home groups. Everyone sees the open groups, their area, day and leader; the house itself and the names only those of the group. The leader and the assistant
 * write each week who came and a short report. A group may have a fixed day and house, or its people propose where to meet and the leader confirms one. Those with the permission 'groups' make the groups and see them all.
 */
class HomeGroupController extends Controller
{
    public function __construct(private Chat $chat, private HomeGroups $groups) {}

    public function index(Request $request)
    {
        $me = $request->user();
        $manage = $me->managesGroups();
        $groups = HomeGroup::with(['leader:id,name,phone', 'assistant:id,name,phone', 'people:id,name,phone', 'meetings' => fn ($q) => $q->where('met_on', '>=', now()->subMonths(6)->toDateString()), 'meetings.people:id', 'plans' => fn ($q) => $q->where('meets_on', '>=', now()->toDateString()), 'plans.people:id,name', 'plans.user:id,name'])
            ->when(! $manage, fn ($q) => $q->where(fn ($q) => $q->where('is_open', true)->orWhere('leader_id', $me->id)->orWhere('assistant_id', $me->id)))->orderByDesc('is_open')->orderBy('name')->get();
        $home = ['region' => $me->region, 'district' => $me->details?->district];

        return ['manage' => $manage, 'home' => $home, 'from' => (int) Operating::get('group_from'), 'regions' => $manage ? $this->regions() : [], 'people' => $manage ? User::active()->orderBy('name')->get(['id', 'name', 'role'])->map(fn ($u) => $u->only(['id', 'name']) + ['leader' => $u->role !== 'member']) : [], 'appoint' => $me->isAdmin(),
            'groups' => $groups->map(function (HomeGroup $g) use ($me, $manage) {
                $lead = $manage || $g->ledBy($me);
                $mine = $g->people->contains('id', $me->id);
                $row = $g->only(['id', 'name', 'area', 'region', 'district', 'weekday', 'start_time', 'about', 'is_open']) + ['leader' => $g->leader?->name, 'assistant' => $g->assistant?->name, 'count' => $g->people->count(), 'mine' => $mine, 'leading' => $g->ledBy($me), 'can_lead' => $lead];
                if ($lead || $mine) {
                    $row += ['chat' => $g->conversation_id, 'plans' => $g->plans->map(fn ($p) => $p->only(['id', 'place', 'meets_on', 'start_time', 'note']) + ['by' => $p->user?->name, 'chosen' => $p->chosen_at !== null, 'names' => $p->people->pluck('name'), 'coming' => $p->people->contains('id', $me->id), 'may_drop' => $lead || ($p->user_id === $me->id && ! $p->chosen_at)])->values()];
                    $row += ['place' => $g->place, 'leader_phone' => $g->leader?->phone, 'members' => $g->people->sortBy('name')->values()->map(fn ($u) => $u->only($lead ? ['id', 'name', 'phone'] : ['id', 'name']))];
                }
                if ($lead) {
                    $held = $g->meetings->where('held', true)->take(4);
                    $row += ['auto' => $g->auto_region !== null] + $g->only(['leader_id', 'assistant_id', 'centre_id']) + ['last_day' => $g->lastDay(), 'late' => $g->isLate(), 'usual' => $held->count() ? (int) round($held->avg(fn ($m) => $m->people->count() + $m->visitors)) : null,
                        'meetings' => $g->meetings->map(fn ($m) => $m->only(['id', 'met_on', 'held', 'topic', 'visitors', 'saved', 'report']) + ['ids' => $m->people->pluck('id')])->values()];
                }

                return $row;
            })];
    }

    public function save(Request $request, ?HomeGroup $group = null)
    {
        abort_unless($request->user()->managesGroups(), 403);
        $active = Rule::exists('users', 'id')->where('status', 'active');
        $data = $request->validate(['name' => 'required|string|max:120', 'leader_id' => ['nullable', 'integer', $active], 'assistant_id' => ['nullable', 'integer', 'different:leader_id', $active], 'centre_id' => 'nullable|integer|exists:centres,id', 'area' => 'nullable|required_without:region|string|max:120', 'region' => 'nullable|string|max:60', 'district' => 'nullable|string|max:120', 'fill' => 'boolean',
            'place' => 'nullable|string|max:200', 'weekday' => 'nullable|integer|min:0|max:6', 'start_time' => 'nullable|required_with:weekday|date_format:H:i', 'about' => 'nullable|string|max:600', 'is_open' => 'boolean']);
        // Only an administrator appoints the guardians, and from the leaders.
        if (! $request->user()->isAdmin()) {
            $data = ['leader_id' => $group?->leader_id, 'assistant_id' => $group?->assistant_id] + $data;
        } elseif (($data['leader_id'] ?? null) && $data['leader_id'] !== $group?->leader_id && ! User::whereKey($data['leader_id'])->where('role', '!=', 'member')->exists()) {
            $this->refuse('leader_id', __('A guardian must be a leader. Make this person a leader first, under Members.'));
        }
        $fill = $data['fill'] ?? false;
        unset($data['fill']);
        if (($data['weekday'] ?? null) === null) {
            $data = ['weekday' => null, 'start_time' => null] + $data;
        }
        $data['area'] = ($data['area'] ?? null) ?: (($data['district'] ?? null) ?: $data['region']);
        $before = $group?->exists ? [$group->leader_id, $group->assistant_id] : [];
        $group = $group?->exists ? tap($group)->update($data) : HomeGroup::create($data);
        $this->appointed($group, array_diff(array_filter([$group->leader_id, $group->assistant_id]), $before));
        if ($fill && $group->region) {
            $new = $this->groups->put($group, $this->groups->alone($group->region, $group->district)->pluck('id')->all());
            $this->groups->welcome($group, $new);
        }
        $this->chat->home($group->fresh(), $before);

        return $this->done(__('Saved'));
    }

    private function appointed(HomeGroup $group, array $ids): void
    {
        Notice::send($ids, "You are now a guardian of the group {$group->name}. Confirm where it meets, and write who came each time.", "Sasa wewe ni mlezi wa kikundi {$group->name}. Thibitisha mahali kinapokutana, na kila mara andika waliohudhuria.", 'home-groups', 'group');
    }

    /** One leader as the guardian of as many groups as chosen. Groups he had that are not chosen are left without one. */
    public function guard(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['leader_id' => ['required', 'integer', Rule::exists('users', 'id')->where('status', 'active')->whereNot('role', 'member')], 'ids' => 'present|array|max:500', 'ids.*' => 'integer'], ['leader_id.exists' => __('A guardian must be a leader. Make this person a leader first, under Members.')]);
        $leader = $data['leader_id'];
        foreach (HomeGroup::where(fn ($q) => $q->where('leader_id', $leader)->orWhereIn('id', $data['ids']))->get() as $group) {
            $was = $group->leader_id;
            $now = in_array($group->id, $data['ids'], true) ? $leader : null;
            if ($was === $now) {
                continue;
            }
            $group->update(['leader_id' => $now] + ($group->assistant_id === $now ? ['assistant_id' => null] : []));
            $now && $this->appointed($group, [$now]);
            $this->chat->home($group->fresh(), array_filter([$was]));
        }
        AuditEntry::record('Chose the groups of a guardian', User::find($leader)->name);

        return $this->done(__('Saved'));
    }

    /** Where members live and how many of them have no group yet. */
    private function regions()
    {
        $in = DB::table('home_group_user')->pluck('user_id')->flip();
        $groups = HomeGroup::where('is_open', true)->whereNotNull('region')->selectRaw('region, count(*) as n')->groupBy('region')->pluck('n', 'region');

        return User::active()->whereNotNull('region')->with('details:user_id,district')->get(['id', 'region'])->groupBy('region')->map(fn ($all, $region) => ['region' => $region, 'people' => $all->count(), 'alone' => $all->reject(fn ($u) => $in->has($u->id))->count(), 'groups' => (int) ($groups[$region] ?? 0),
            'districts' => $all->reject(fn ($u) => $in->has($u->id))->countBy(fn ($u) => $u->details?->district ?: '')->except('')->sortDesc()])->sortByDesc('alone')->values();
    }

    /** A group that has met is only closed, so its record stays. */
    public function destroy(Request $request, HomeGroup $group)
    {
        abort_unless($request->user()->managesGroups(), 403);
        abort_if($group->meetings()->exists(), 409, __('This group has already met. Close it instead, so that its record stays.'));
        abort_if($group->auto_region, 409, __('The system would make this group again. Close it instead.'));
        $chat = $group->conversation;
        $group->delete();
        $chat?->update(['archived_at' => now()]);
        AuditEntry::record('Deleted a home group', $group->name);

        return $this->done(__('Removed'));
    }

    /** A person is in one group at a time: joining another moves them. */
    public function join(Request $request, HomeGroup $group)
    {
        $me = $request->user();
        if (! $request->validate(['in' => 'required|boolean'])['in']) {
            $group->people()->detach($me->id);
            $me->updateQuietly(['group_by_region' => false]);   // the system does not put them back
            $this->chat->home($group, [$me->id]);
            Notice::send([$group->leader_id, $group->assistant_id], "{$me->name} left the group {$group->name}.", "{$me->name} ameondoka kwenye kikundi {$group->name}.", 'home-groups', 'group');

            return $this->done(__('You have left the group'));
        }
        abort_unless($group->is_open, 409, __('This group is closed.'));
        $this->groups->put($group, [$me->id]);
        $me->updateQuietly(['group_by_region' => true]);
        $this->chat->home($group);
        Notice::send([$group->leader_id, $group->assistant_id], "{$me->name} joined your group {$group->name}. Phone: {$me->phone}.", "{$me->name} amejiunga na kikundi chako {$group->name}. Simu: {$me->phone}.", 'home-groups', 'group');

        return $this->done(__('Welcome. You now see the place and the people of your group.'));
    }

    public function members(Request $request, HomeGroup $group)
    {
        abort_unless($request->user()->managesGroups(), 403);
        $ids = User::active()->whereIn('id', $request->validate(['ids' => 'present|array|max:500', 'ids.*' => 'integer'])['ids'])->pluck('id');
        $was = $group->everyone();
        $new = DB::transaction(function () use ($group, $ids) {
            $out = $group->people()->pluck('users.id')->diff($ids);
            $group->people()->detach($out);
            User::whereIn('id', $out)->update(['group_by_region' => false]);
            User::whereIn('id', $ids)->update(['group_by_region' => true]);

            return $this->groups->put($group, $ids->all());
        });
        $this->chat->home($group, $was);
        $this->groups->welcome($group, $new);

        return $this->done(__('Saved'));
    }

    // ---------- Where to meet ----------

    private function inside(Request $request, HomeGroup $group): bool
    {
        $lead = $request->user()->managesGroups() || $group->ledBy($request->user());
        abort_unless($lead || $group->people()->whereKey($request->user()->id)->exists(), 403);

        return $lead;
    }

    /** Anyone of the group proposes a place, a day and a time. */
    public function propose(Request $request, HomeGroup $group)
    {
        $this->inside($request, $group);
        abort_unless($group->is_open, 409, __('This group is closed.'));
        $data = $request->validate(['place' => 'required|string|max:200', 'meets_on' => 'required|date_format:Y-m-d|after_or_equal:today|before:'.now()->addMonths(6)->toDateString(), 'start_time' => 'required|date_format:H:i', 'note' => 'nullable|string|max:300']);
        abort_if($group->plans()->where('meets_on', '>=', now()->toDateString())->count() >= 10, 409, __('There are already ten proposals. Choose one of them first.'));
        $plan = $group->plans()->create($data + ['user_id' => $request->user()->id]);
        $plan->people()->attach($request->user()->id);
        [$en, $sw] = $plan->words();
        Notice::send(array_diff($group->everyone(), [$request->user()->id]), "{$request->user()->name} proposes where to meet. $en. Can you come?", "{$request->user()->name} amependekeza mahali pa kukutana. $sw. Utaweza kuja?", 'home-groups', 'group');

        return $this->done(__('Your proposal was sent to the group.'));
    }

    public function come(Request $request, HomeGroup $group, HomeGroupPlan $plan)
    {
        $this->inside($request, $group);
        abort_unless($plan->home_group_id === $group->id, 404);
        $request->validate(['in' => 'required|boolean'])['in'] ? $plan->people()->syncWithoutDetaching([$request->user()->id]) : $plan->people()->detach($request->user()->id);

        return $this->done(__('Saved'));
    }

    /** The leader confirms one: that is where the group meets that day. */
    public function choose(Request $request, HomeGroup $group, HomeGroupPlan $plan)
    {
        abort_unless($this->inside($request, $group), 403);
        abort_unless($plan->home_group_id === $group->id, 404);
        abort_if($plan->meets_on < now()->toDateString(), 409, __('That day has passed.'));
        $group->plans()->where('meets_on', $plan->meets_on)->whereKeyNot($plan->id)->update(['chosen_at' => null]);
        $plan->update(['chosen_at' => now(), 'reminded_on' => $plan->meets_on === now()->toDateString() ? now()->toDateString() : null]);
        [$en, $sw] = $plan->words();
        Notice::send(array_diff($group->everyone(), [$request->user()->id]), "The place to meet is confirmed. $en.", "Mahali pa kukutana pamethibitishwa. $sw.", 'home-groups', 'group');

        return $this->done(__('Confirmed. The group has been told.'));
    }

    public function drop(Request $request, HomeGroup $group, HomeGroupPlan $plan)
    {
        $lead = $this->inside($request, $group);
        abort_unless($plan->home_group_id === $group->id && ($lead || ($plan->user_id === $request->user()->id && ! $plan->chosen_at)), 403);
        [$en, $sw] = $plan->words();
        $plan->chosen_at && $plan->meets_on >= now()->toDateString() && Notice::send(array_diff($group->everyone(), [$request->user()->id]), "This meeting is cancelled. $en.", "Mkutano huu umefutwa. $sw.", 'home-groups', 'group');
        $plan->delete();

        return $this->done(__('Removed'));
    }

    /** What happened on one day. Written again for the same day, it takes the place of the first. */
    public function meeting(Request $request, HomeGroup $group)
    {
        abort_unless($request->user()->managesGroups() || $group->ledBy($request->user()), 403);
        $data = $request->validate(['met_on' => 'required|date_format:Y-m-d|before_or_equal:today|after:2020-01-01', 'held' => 'required|boolean', 'topic' => 'nullable|string|max:190', 'visitors' => 'integer|min:0|max:1000', 'saved' => 'integer|min:0|max:1000', 'report' => 'nullable|string|max:2000', 'ids' => 'present|array|max:500', 'ids.*' => 'integer']);
        $ids = $data['held'] ? $data['ids'] : [];
        unset($data['ids']);
        if (! $data['held']) {
            $data = ['visitors' => 0, 'saved' => 0] + $data;
        }
        DB::transaction(function () use ($group, $data, $ids, $request) {
            $row = HomeGroupMeeting::updateOrCreate(['home_group_id' => $group->id, 'met_on' => $data['met_on']], $data + ['created_by' => $request->user()->id]);
            // Someone who came then and has moved to another group since stays in the record.
            $may = $group->people()->pluck('users.id')->merge($row->people()->pluck('users.id'));
            $row->people()->sync($may->intersect($ids)->unique()->values());
        });

        return $this->done(__('Saved'));
    }

    public function forget(Request $request, HomeGroup $group, HomeGroupMeeting $meeting)
    {
        abort_unless($meeting->home_group_id === $group->id && ($request->user()->managesGroups() || $group->ledBy($request->user())), 403);
        $meeting->delete();

        return $this->done(__('Removed'));
    }
}
