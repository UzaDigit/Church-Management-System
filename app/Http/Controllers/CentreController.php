<?php

namespace App\Http\Controllers;

use App\Models\Centre;
use App\Models\Contribution;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** One partner centre: its people, classes and figures, for the person who leads it. Administrators see every centre. */
class CentreController extends Controller
{
    public function show(Request $request)
    {
        $me = $request->user();
        $all = Centre::when(! $me->isAdmin(), fn ($q) => $q->where('leader_id', $me->id))->orderBy('name')->get(['id', 'name', 'church', 'region', 'contact', 'is_open', 'leader_id']);
        abort_if($all->isEmpty(), $me->isAdmin() ? 404 : 403);
        $centre = $request->filled('centre') ? $all->firstWhere('id', (int) $request->query('centre')) : $all->first();
        abort_unless($centre, 403);

        $people = User::active()->where('centre_id', $centre->id)->orderBy('name')->get(['id', 'name', 'phone', 'joined_on', 'weeks_completed', 'completed_on']);
        $came = DB::table('activity_user')->join('activities', 'activities.id', '=', 'activity_user.activity_id')->where('attended', true)->whereIn('user_id', $people->pluck('id'))->groupBy('user_id')
            ->selectRaw('user_id, max(starts_on) as last, sum(case when starts_on >= ? then 1 else 0 end) as lately', [now()->subDays(30)->toDateString()])->get()->keyBy('user_id');
        $classes = StudyClass::where('centre_id', $centre->id)->withCount('students')->orderByDesc('is_open')->byDate()->get(['id', 'name', 'name_en', 'starts_on', 'is_open']);
        $months = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonthsNoOverflow($i)->format('Y-m'));

        return [
            'centres' => $all->map->only(['id', 'name']), 'centre' => $centre->only(['id', 'name', 'church', 'region', 'contact', 'is_open']) + ['leader' => $centre->leader_id ? User::whereKey($centre->leader_id)->value('name') : null],
            'figures' => [
                'members' => $people->count(), 'waiting' => User::where('status', 'pending')->where('centre_id', $centre->id)->count(), 'new' => $people->where('joined_on', '>=', now()->startOfYear()->toDateString())->count(),
                'graduates' => $people->whereNotNull('completed_on')->count(), 'came' => $came->where('lately', '>', 0)->count(), 'classes' => $classes->where('is_open', true)->count(),
            ] + ($me->seesFinance() ? ['given' => (int) Contribution::where('status', 'confirmed')->whereIn('user_id', $people->pluck('id'))->where('paid_on', '>=', now()->startOfYear()->toDateString())->sum('amount')] : []),
            'months' => $months->map(fn ($m) => ['month' => $m, 'n' => $people->filter(fn ($p) => str_starts_with((string) $p->joined_on, $m))->count()]),
            'people' => $people->map(fn ($p) => $p->only(['id', 'name', 'phone', 'joined_on']) + ['weeks' => $p->weeks_completed, 'graduated' => (bool) $p->completed_on, 'last' => $came[$p->id]->last ?? null]),
            'classes' => $classes->map(fn ($c) => $c->only(['id', 'name', 'name_en', 'starts_on', 'is_open']) + ['students' => $c->students_count]),
        ];
    }
}
