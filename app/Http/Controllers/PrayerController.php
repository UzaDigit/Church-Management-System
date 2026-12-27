<?php

namespace App\Http\Controllers;

use App\Models\PrayerRequest;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\Request;

class PrayerController extends Controller
{
    public function store(Request $request)
    {
        PrayerRequest::create($request->validate(['body' => 'required|string|max:2000', 'visibility' => 'required|in:team,all']) + ['user_id' => $request->user()->id]);
        // Only that there is one; a prayer request can be private.
        Notice::send(User::active()->with('department')->get()->filter(fn (User $u) => $u->seesTeamPrayers())->pluck('id'), 'A new prayer request was added.', 'Kuna ombi jipya la maombi.', 'prayer', 'prayer');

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
