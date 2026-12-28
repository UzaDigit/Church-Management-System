<?php

namespace App\Services;

use App\Models\FollowUp;
use App\Models\MemberDetail;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The salvation figures of the KDTC report and of the advanced analytics. Numbers only: no name, phone or word of anyone. */
class SalvationReport
{
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$a, $b] = [$from->toDateString(), $to->toDateString()];
        $asked = FollowUp::where('reason', 'salvation')->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->get(['user_id', 'assigned_to', 'done_on']);
        $done = FollowUp::where('reason', 'salvation')->whereBetween('done_on', [$a, $b])->get(['user_id', 'result', 'created_at', 'done_on']);
        $open = $asked->whereNull('done_on');
        $results = $done->countBy(fn ($f) => $f->result ?? 'none');
        $ends = DB::table('journey_ends')->whereBetween('ended_on', [$a, $b])->get(['user_id', 'was_saved']);

        return [
            'asked' => $asked->count(), 'visitors' => $asked->whereNull('user_id')->count(),
            'waiting' => $open->whereNull('assigned_to')->count(), 'progress' => $open->whereNotNull('assigned_to')->count(), 'done' => $done->count(),
            'days' => $done->isEmpty() ? null : round($done->avg(fn ($f) => max(0, CarbonImmutable::parse($f->created_at->toDateString())->diffInDays($f->done_on))), 1),
            'results' => collect(FollowUp::RESULTS + ['none' => 1])->keys()->map(fn ($k) => ['key' => $k, 'value' => $results[$k] ?? 0])->filter(fn ($r) => $r['key'] !== 'none' || $r['value'])->values()->all(),
            'received' => $results['saved'] ?? 0,
            'members_saved' => MemberDetail::where('saved', 'yes')->whereBetween('saved_when', [substr($a, 0, 7), substr($b, 0, 7)])->count(),
            'ends' => ['saved' => $ends->where('was_saved', true)->count(), 'saved_members' => $ends->where('was_saved', true)->whereNotNull('user_id')->count(), 'others' => $ends->where('was_saved', false)->count()],
            'standing' => $this->standing(),
        ];
    }

    /** What the active members answered about themselves, as it is today. */
    private function standing(): array
    {
        $told = MemberDetail::whereIn('user_id', User::active()->select('id'))->whereIn('saved', ['yes', 'no'])->get(['saved', 'saved_ready']);
        $no = $told->where('saved', 'no');

        return ['saved' => $told->where('saved', 'yes')->count(), 'ready' => $no->where('saved_ready', 'yes')->count(), 'talk' => $no->where('saved_ready', 'talk')->count(),
            'not_yet' => $no->whereNotIn('saved_ready', ['yes', 'talk'])->count(), 'unknown' => User::active()->count() - $told->count()];
    }
}
