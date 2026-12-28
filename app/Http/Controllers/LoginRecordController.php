<?php

namespace App\Http\Controllers;

use App\Models\LoginRecord;
use App\Models\User;
use App\Services\Chat;
use Illuminate\Http\Request;

class LoginRecordController extends Controller
{
    /** The latest of each member. Administrators only (see routes/web.php). */
    public function index()
    {
        $last = LoginRecord::whereIn('id', LoginRecord::selectRaw('max(id)')->groupBy('user_id'))->get()->keyBy('user_id');

        return User::whereIn('status', ['active', 'pending'])->orderBy('name')->get(['id', 'name', 'region', 'last_seen'])
            ->map(fn ($u) => $u->only(['id', 'name', 'region']) + ['seen' => $u->last_seen?->timestamp, 'last' => $last->get($u->id)?->present()])
            ->sortByDesc(fn ($r) => $r['last']['at'] ?? '')->values();
    }

    public function member(User $member) { return LoginRecord::where('user_id', $member->id)->latest('id')->limit(50)->get()->map->present(); }

    /** The phone's own place. Only after the member agreed, and never of someone under 18. */
    public function phone(Request $request)
    {
        $me = $request->user();
        abort_if(Chat::isYoung($me), 403);
        $data = $request->validate(['agree' => 'nullable|boolean', 'lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180']);
        if ($data['agree'] ?? false) {
            $me->update(['place_agreed_at' => $me->place_agreed_at ?? now()]);
        }
        abort_unless($me->place_agreed_at, 403);
        LoginRecord::phone($request, $me, (float) $data['lat'], (float) $data['lng']);

        return $this->done();
    }

    /** Changed their mind: the places the phone gave are removed too. */
    public function stop(Request $request)
    {
        $request->user()->update(['place_agreed_at' => null]);
        LoginRecord::where('user_id', $request->user()->id)->update(['gps_lat' => null, 'gps_lng' => null, 'gps_town' => null, 'gps_region' => null, 'gps_country' => null, 'gps_km' => null]);

        return $this->done(__('Your phone no longer tells KDTC where you are, and the places it gave were deleted.'));
    }

    public function mine(Request $request) { return LoginRecord::where('user_id', $request->user()->id)->latest('id')->limit(10)->get()->map->present(); }
}
