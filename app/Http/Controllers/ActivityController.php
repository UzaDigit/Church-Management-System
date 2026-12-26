<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActivityController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate(['title' => 'required|string|max:190', 'details' => 'nullable|string|max:2000', 'starts_on' => 'required|date_format:Y-m-d', 'start_time' => 'nullable|date_format:H:i', 'department_id' => 'required|integer|exists:departments,id', 'is_public' => 'boolean']);
        abort_unless($request->user()->managesActivitiesOf((int) $data['department_id']), 403);
        Activity::create(['title_sw' => $data['title'], 'title_en' => $data['title'], 'details_sw' => $data['details'] ?? null, 'details_en' => $data['details'] ?? null]
            + collect($data)->except(['title', 'details'])->all());

        return $this->done(__('Activity added'));
    }

    public function destroy(Request $request, Activity $activity)
    {
        abort_unless($request->user()->managesActivitiesOf($activity->department_id), 403);
        // Cancelled, not deleted, so the weekly schedule does not create it again.
        $activity->update(['cancelled' => true]);

        return $this->done(__('Removed'));
    }

    public function going(Request $request, Activity $activity)
    {
        abort_if($activity->cancelled, 404);
        $going = $request->validate(['going' => 'required|boolean'])['going'];
        $activity->people()->syncWithoutDetaching([$request->user()->id => ['going' => $going]]);

        return $this->done();
    }

    public function attendance(Request $request, Activity $activity)
    {
        abort_unless($request->user()->managesActivitiesOf($activity->department_id) && ! $activity->month_only, 403);
        $ids = User::active()->whereIn('id', $request->validate(['ids' => 'present|array|max:5000', 'ids.*' => 'integer'])['ids'])->pluck('id');
        DB::transaction(function () use ($activity, $ids) {
            DB::table('activity_user')->where('activity_id', $activity->id)->update(['attended' => false]);
            $activity->people()->syncWithoutDetaching($ids->mapWithKeys(fn ($id) => [$id => ['attended' => true]])->all());
        });

        return $this->done(__('Attendance saved'));
    }
}
