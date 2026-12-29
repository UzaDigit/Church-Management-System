<?php

namespace App\Services;

use App\Models\HomeGroup;
use App\Models\Notice;
use App\Models\User;
use App\Support\Operating;
use Illuminate\Support\Facades\DB;

/**
 * Who is in which home group, and the groups the system makes by itself: when enough active members said they live in one region (operating rule 'group_from'),
 * its group is made with a chat, everyone there without a group is put in it, and so is whoever comes later. A person who left, or was taken out, is not put back.
 */
class HomeGroups
{
    /** People abroad live too far apart for one group. */
    private const ABROAD = 'Nje ya Tanzania';

    public function __construct(private Chat $chat) {}

    /** A person is in one group at a time. @return array the ids that were not in this group before */
    public function put(HomeGroup $group, array $ids): array
    {
        $new = array_values(array_diff($ids, $group->people()->pluck('users.id')->all()));
        $old = DB::table('home_group_user')->whereIn('user_id', $new)->get()->groupBy('home_group_id');
        DB::table('home_group_user')->whereIn('user_id', $new)->delete();
        $group->people()->attach($new);
        foreach (HomeGroup::whereIn('id', $old->keys())->get() as $other) {
            $this->chat->home($other, $old[$other->id]->pluck('user_id')->all());
        }

        return $new;
    }

    public function welcome(HomeGroup $group, array $new): void
    {
        Notice::send($new, "You were added to the home group {$group->name}. Open it to agree where to meet, or to write in its chat.", "Umeongezwa kwenye kikundi cha nyumbani {$group->name}. Kifungue mkubaliane mahali pa kukutana, au uandike kwenye mazungumzo yake.", 'home-groups', 'group');
    }

    /** Active members who live there and are in no group. */
    public function alone(string $region, ?string $district = null)
    {
        return User::active()->where('region', $region)->when($district, fn ($q) => $q->whereHas('details', fn ($q) => $q->where('district', $district)))->whereNotIn('id', DB::table('home_group_user')->select('user_id'));
    }

    /** Makes the groups that are due and fills them: all the regions, or the one where something changed. */
    public function run(?string $only = null): void
    {
        $counts = User::active()->whereNotNull('region')->whereNotIn('region', ['', self::ABROAD])->when($only, fn ($q) => $q->where('region', $only))->selectRaw('region, count(*) as n')->groupBy('region')->pluck('n', 'region');
        $groups = HomeGroup::whereNotNull('auto_region')->get()->keyBy('auto_region');
        foreach ($counts as $region => $n) {
            $group = $groups[$region] ?? null;
            if (! $group && $n < (int) Operating::get('group_from')) {
                continue;
            }
            $made = false;
            if (! $group) {
                $group = HomeGroup::createOrFirst(['auto_region' => $region], ['name' => "KDTC $region", 'region' => $region, 'area' => $region, 'is_open' => true]);
                $made = $group->wasRecentlyCreated;
                $group = $group->fresh();
            }
            if (! $group->is_open) {
                continue;
            }
            $new = $this->put($group, $this->alone($region)->where('group_by_region', true)->pluck('id')->all());
            if ($new || $made) {
                $this->chat->home($group);
                $this->welcome($group, $new);
            }
            $made && Notice::send(User::office(null), "$n members live in $region, so the system made the group {$group->name}. Appoint its guardian.", "Wanachama $n wanaishi $region, hivyo mfumo umeunda kikundi {$group->name}. Teua mlezi wake.", 'home-groups', 'group');
        }
    }

    /** After someone was approved or changed the region: out of the group of the region left, into the one of the new. */
    public function moved(User $user): void
    {
        foreach (HomeGroup::whereNotNull('auto_region')->where('auto_region', '!=', (string) $user->region)->whereHas('people', fn ($q) => $q->whereKey($user->id))->get() as $old) {
            if ($old->ledBy($user)) {
                continue;
            }
            $old->people()->detach($user->id);
            $this->chat->home($old, [$user->id]);
        }
        $user->region && $user->isActive() && $this->run($user->region);
    }
}
