<?php

namespace App\Services;

use App\Support\Operating;
use App\Models\FollowUp;
use App\Models\GrowthCheck;
use App\Models\StudyClass;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Growth
{
    /** Steps that can be seen in what people do. They are independent, not a ranking of people. */
    public const STEPS = ['joined', 'attending', 'learning', 'completed', 'serving', 'discipling'];

    /** @param Collection<int, User> $users */
    public function steps(Collection $users, ?CarbonInterface $on = null): Collection
    {
        $on ??= now();
        $ids = $users->pluck('id');
        $attended = DB::table('activity_user')->join('activities', 'activities.id', '=', 'activity_user.activity_id')->whereIn('user_id', $ids)
            ->where('attended', true)->whereBetween('activities.starts_on', [$on->copy()->subDays(90)->toDateString(), $on->toDateString()])->groupBy('user_id')->selectRaw('user_id, count(*) as total')->pluck('total', 'user_id');
        $worked = Task::whereIn('assigned_to', $ids)->whereBetween('done_on', [$on->copy()->subDays(180)->toDateString(), $on->toDateString()])->distinct()->pluck('assigned_to')->flip();
        $teaches = StudyClass::whereIn('teacher_id', $ids)->distinct()->pluck('teacher_id')->flip();
        $cares = FollowUp::whereIn('assigned_to', $ids)->whereNotNull('done_on')->distinct()->pluck('assigned_to')->flip();

        return $users->mapWithKeys(fn (User $u) => [$u->id => [
            'joined' => true,
            'attending' => ($attended[$u->id] ?? 0) >= Operating::get('steady_sessions'),
            'learning' => $u->weeks_completed >= 1,
            'completed' => $u->completed_on !== null,
            'serving' => $u->department_id !== null && (in_array($u->position, ['leader', 'assistant'], true) || isset($worked[$u->id])),
            'discipling' => isset($teaches[$u->id]) || isset($cares[$u->id]),
        ]]);
    }

    public function isDue(User $user): bool
    {
        $last = GrowthCheck::where('user_id', $user->id)->max('taken_on');

        return ! $last || $last <= now()->subDays(Operating::get('growth_days'))->toDateString();
    }

    /** For leaders: counts and averages only, and no average from fewer than five people. */
    public function overview(?CarbonInterface $on = null): array
    {
        $on = $on && $on->lt(now()) ? $on : now();
        $users = User::active()->get(['id', 'department_id', 'position', 'weeks_completed', 'completed_on']);
        $steps = $this->steps($users, $on);
        $checks = GrowthCheck::where('taken_on', '<=', $on->toDateString())->whereIn('user_id', $users->pluck('id'))->orderBy('taken_on')->orderBy('id')->get()->groupBy('user_id');
        $latest = $checks->map->last()->filter(fn ($c) => $c->taken_on >= $on->copy()->subDays(180)->toDateString());
        $twice = $checks->filter(fn ($g) => $g->count() > 1);
        $least = config('growth.smallest_group');
        // One to four private checks could be worked out from the average once the others are known, so they are left out.
        $safe = fn (Collection $people, $open) => ($hidden = $people->reject($open)->count()) && $hidden < $least ? $people->filter($open) : $people;
        $now = $safe($latest, fn ($c) => $c->for_leaders);
        $twice = $safe($twice, fn ($g) => $g->first()->for_leaders && $g->last()->for_leaders);
        $average = fn (Collection $list) => $list->count() < $least ? null : collect(array_keys(config('growth.areas')))
            ->mapWithKeys(fn ($a) => [$a => round($list->map(fn ($c) => $c->areas()[$a])->filter()->avg() ?? 0, 1)]);

        return [
            'members' => $users->count(), 'took_part' => $latest->count(), 'least' => $least,
            'steps' => collect(self::STEPS)->mapWithKeys(fn ($s) => [$s => $steps->where($s, true)->count()]),
            'now' => $average($now->values()),
            // The same people at their first and latest check, so the change is real and not a change of people.
            'compared' => $twice->count(), 'first' => $average($twice->map->first()->values()), 'last' => $average($twice->map->last()->values()),
        ];
    }
}
