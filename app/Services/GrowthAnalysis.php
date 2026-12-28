<?php

namespace App\Services;

use App\Support\Operating;
use App\Models\Department;
use App\Models\FollowUp;
use App\Models\GrowthCheck;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Support\Collection;

/** For the administrator: each person who chose to show their self-check, and groups made of those people only. */
class GrowthAnalysis
{
    public function __construct(private Growth $growth) {}

    public function build(): array
    {
        $users = User::active()->orderBy('name')->get(['id', 'name', 'phone', 'department_id', 'position', 'weeks_completed', 'completed_on']);
        $checks = GrowthCheck::whereIn('user_id', $users->pluck('id'))->orderBy('taken_on')->orderBy('id')->get()->groupBy('user_id');
        $steps = $this->growth->steps($users);
        $followed = FollowUp::whereNull('done_on')->whereNotNull('user_id')->pluck('user_id')->flip();

        [$shown, $hidden] = $users->filter(fn ($u) => isset($checks[$u->id]))->partition(fn ($u) => $checks[$u->id]->last()->for_leaders);
        $people = $shown->map(function (User $u) use ($checks, $steps, $followed) {
            $open = $checks[$u->id]->where('for_leaders', true)->values();
            $last = $open->last();
            $before = $open->count() > 1 ? $open[$open->count() - 2] : null;
            $overall = $this->overall($last->areas());
            $change = $before ? round($overall - $this->overall($before->areas()), 1) : null;

            return $u->only(['id', 'name', 'phone', 'department_id']) + [
                'taken_on' => $last->taken_on, 'areas' => $last->areas(), 'before' => $before?->areas(), 'overall' => $overall, 'change' => $change,
                // Someone to talk to soon: low as a whole, very low somewhere, or clearly lower than last time.
                'attention' => $overall < Operating::get('growth_low') || min(array_filter($last->areas())) <= Operating::get('growth_area') || ($change !== null && $change <= -Operating::get('growth_drop')),
                'low_items' => array_keys(array_filter($last->answers, fn ($v) => $v <= 2)),
                'next_step' => $last->next_step, 'steps' => $steps[$u->id], 'followed' => isset($followed[$u->id]),
                'history' => $open->map(fn ($c) => ['taken_on' => $c->taken_on, 'overall' => $this->overall($c->areas())]),
            ];
        })->sortBy([['attention', 'desc'], ['overall', 'asc']])->values();

        return [
            'members' => $users->count(), 'people' => $people, 'areas' => $this->areas($people), 'groups' => $this->groups($users, $people),
            'overall' => $people->isEmpty() ? null : round($people->avg('overall'), 1),
            'private' => $hidden->pluck('name')->values(),
            'missing' => $users->reject(fn ($u) => isset($checks[$u->id]))->pluck('name')->values(),
            'due' => $this->due()->count(),
        ];
    }

    /** Active members who have never answered, or whose last check is more than three months old. */
    public function due(): Collection
    {
        $recent = GrowthCheck::where('taken_on', '>', now()->subDays(Operating::get('growth_days'))->toDateString())->distinct()->pluck('user_id');

        return User::active()->whereNotIn('id', $recent)->pluck('id');
    }

    private function overall(array $areas): float
    {
        return round(collect($areas)->filter()->avg() ?? 0, 1);
    }

    private function areas(Collection $people): array
    {
        return $people->isEmpty() ? [] : collect(array_keys(config('growth.areas')))->map(function ($key) use ($people) {
            $values = $people->pluck("areas.$key")->filter();

            return ['key' => $key, 'average' => round($values->avg() ?? 0, 1), 'low' => $values->filter(fn ($v) => $v < Operating::get('growth_low'))->count(),
                'mid' => $values->filter(fn ($v) => $v >= Operating::get('growth_low') && $v < Operating::get('growth_strong'))->count(), 'strong' => $values->filter(fn ($v) => $v >= Operating::get('growth_strong'))->count()];
        })->sortBy('average')->values()->all();
    }

    private function groups(Collection $users, Collection $people): array
    {
        $group = function (string $kind, array $name, Collection $ids) use ($people) {
            $rows = $people->whereIn('id', $ids);
            $areas = $this->areas($rows->values());

            return $name + ['kind' => $kind, 'members' => $ids->count(), 'answered' => $rows->count(), 'average' => $rows->isEmpty() ? null : round($rows->avg('overall'), 1),
                'attention' => $rows->where('attention', true)->count(), 'lowest' => array_column(array_slice($areas, 0, 2), 'key')];
        };
        $departments = Department::orderBy('id')->get()->map(fn ($d) => $group('department', $d->only(['name_sw', 'name_en']), $users->where('department_id', $d->id)->pluck('id')));
        $classes = StudyClass::with('students:id')->latest('id')->limit(30)->get()->map(fn ($c) => $group('class', ['name_sw' => $c->name, 'name_en' => $c->english()], $users->whereIn('id', $c->students->pluck('id'))->pluck('id')));

        return $departments->concat($classes)->where('members', '>', 0)->sortBy(fn ($g) => $g['average'] ?? 9)->values()->all();
    }
}
