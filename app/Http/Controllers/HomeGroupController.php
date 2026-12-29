<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\HomeGroup;
use App\Models\HomeGroupMeeting;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Home groups. Everyone sees the open groups, their area, day and leader; the house itself and the names only those of the group. The leader and the assistant
 * write each week who came and a short report. Those with the permission 'groups' make the groups and see them all.
 */
class HomeGroupController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user();
        $manage = $me->managesGroups();
        $groups = HomeGroup::with(['leader:id,name,phone', 'assistant:id,name,phone', 'people:id,name,phone', 'meetings' => fn ($q) => $q->where('met_on', '>=', now()->subMonths(6)->toDateString()), 'meetings.people:id'])
            ->when(! $manage, fn ($q) => $q->where(fn ($q) => $q->where('is_open', true)->orWhere('leader_id', $me->id)->orWhere('assistant_id', $me->id)))->orderByDesc('is_open')->orderBy('name')->get();

        return ['manage' => $manage, 'people' => $manage ? User::active()->orderBy('name')->get(['id', 'name']) : [],
            'groups' => $groups->map(function (HomeGroup $g) use ($me, $manage) {
                $lead = $manage || $g->ledBy($me);
                $mine = $g->people->contains('id', $me->id);
                $row = $g->only(['id', 'name', 'area', 'weekday', 'start_time', 'about', 'is_open']) + ['leader' => $g->leader?->name, 'assistant' => $g->assistant?->name, 'count' => $g->people->count(), 'mine' => $mine, 'leading' => $g->ledBy($me), 'can_lead' => $lead];
                if ($lead || $mine) {
                    $row += ['place' => $g->place, 'leader_phone' => $g->leader?->phone, 'members' => $g->people->sortBy('name')->values()->map(fn ($u) => $u->only($lead ? ['id', 'name', 'phone'] : ['id', 'name']))];
                }
                if ($lead) {
                    $held = $g->meetings->where('held', true)->take(4);
                    $row += $g->only(['leader_id', 'assistant_id', 'centre_id']) + ['last_day' => $g->lastDay(), 'late' => $g->isLate(), 'usual' => $held->count() ? (int) round($held->avg(fn ($m) => $m->people->count() + $m->visitors)) : null,
                        'meetings' => $g->meetings->map(fn ($m) => $m->only(['id', 'met_on', 'held', 'topic', 'visitors', 'saved', 'report']) + ['ids' => $m->people->pluck('id')])->values()];
                }

                return $row;
            })];
    }

    public function save(Request $request, ?HomeGroup $group = null)
    {
        abort_unless($request->user()->managesGroups(), 403);
        $active = Rule::exists('users', 'id')->where('status', 'active');
        $data = $request->validate(['name' => 'required|string|max:120', 'leader_id' => ['nullable', 'integer', $active], 'assistant_id' => ['nullable', 'integer', 'different:leader_id', $active], 'centre_id' => 'nullable|integer|exists:centres,id', 'area' => 'required|string|max:120',
            'place' => 'nullable|string|max:200', 'weekday' => 'required|integer|min:0|max:6', 'start_time' => 'required|date_format:H:i', 'about' => 'nullable|string|max:600', 'is_open' => 'boolean']);
        $before = $group?->exists ? [$group->leader_id, $group->assistant_id] : [];
        $group = $group?->exists ? tap($group)->update($data) : HomeGroup::create($data);
        Notice::send(array_diff(array_filter([$group->leader_id, $group->assistant_id]), $before), "You lead the home group: {$group->name}. Write each week who came.", "Unaongoza kikundi cha nyumbani: {$group->name}. Kila wiki andika waliohudhuria.", 'home-groups', 'group');

        return $this->done(__('Saved'));
    }

    /** A group that has met is only closed, so its record stays. */
    public function destroy(Request $request, HomeGroup $group)
    {
        abort_unless($request->user()->managesGroups(), 403);
        abort_if($group->meetings()->exists(), 409, __('This group has already met. Close it instead, so that its record stays.'));
        $group->delete();
        AuditEntry::record('Deleted a home group', $group->name);

        return $this->done(__('Removed'));
    }

    /** A person is in one group at a time: joining another moves them. */
    public function join(Request $request, HomeGroup $group)
    {
        $me = $request->user();
        if (! $request->validate(['in' => 'required|boolean'])['in']) {
            $group->people()->detach($me->id);
            Notice::send([$group->leader_id, $group->assistant_id], "{$me->name} left the group {$group->name}.", "{$me->name} ameondoka kwenye kikundi {$group->name}.", 'home-groups', 'group');

            return $this->done(__('You have left the group'));
        }
        abort_unless($group->is_open, 409, __('This group is closed.'));
        $this->put($group, [$me->id]);
        Notice::send([$group->leader_id, $group->assistant_id], "{$me->name} joined your group {$group->name}. Phone: {$me->phone}.", "{$me->name} amejiunga na kikundi chako {$group->name}. Simu: {$me->phone}.", 'home-groups', 'group');

        return $this->done(__('Welcome. You now see the place and the people of your group.'));
    }

    public function members(Request $request, HomeGroup $group)
    {
        abort_unless($request->user()->managesGroups(), 403);
        $ids = User::active()->whereIn('id', $request->validate(['ids' => 'present|array|max:500', 'ids.*' => 'integer'])['ids'])->pluck('id');
        $new = DB::transaction(function () use ($group, $ids) {
            $group->people()->detach($group->people()->pluck('users.id')->diff($ids));

            return $this->put($group, $ids->all());
        });
        Notice::send($new, "You were added to the home group {$group->name}.", "Umeongezwa kwenye kikundi cha nyumbani {$group->name}.", 'home-groups', 'group');

        return $this->done(__('Saved'));
    }

    /** @return array the ids that were not in the group before */
    private function put(HomeGroup $group, array $ids): array
    {
        $new = array_values(array_diff($ids, $group->people()->pluck('users.id')->all()));
        DB::table('home_group_user')->whereIn('user_id', $new)->delete();
        $group->people()->attach($new);

        return $new;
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
