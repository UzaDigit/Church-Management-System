<?php

namespace App\Http\Controllers;

use App\Models\PrayerRequest;
use Illuminate\Http\Request;

class PrayerController extends Controller
{
    public function store(Request $request)
    {
        PrayerRequest::create($request->validate(['body' => 'required|string|max:2000', 'visibility' => 'required|in:team,all']) + ['user_id' => $request->user()->id]);

        return $this->done(__('Sent'));
    }

    public function praying(Request $request, PrayerRequest $prayer)
    {
        abort_unless($prayer->visibility === 'all' || $request->user()->seesTeamPrayers(), 404);
        $prayer->praying()->toggle($request->user()->id);

        return $this->done();
    }

    public function answered(Request $request, PrayerRequest $prayer)
    {
        abort_unless($prayer->user_id === $request->user()->id, 404);
        $prayer->update(['answered' => true]);

        return $this->done();
    }

    public function destroy(Request $request, PrayerRequest $prayer)
    {
        abort_unless($prayer->user_id === $request->user()->id || $request->user()->isAdmin(), 404);
        $prayer->delete();

        return $this->done(__('Removed'));
    }
}
