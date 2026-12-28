<?php

namespace App\Http\Controllers;

use App\Models\LoginRecord;
use App\Models\User;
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

    public function mine(Request $request) { return LoginRecord::where('user_id', $request->user()->id)->latest('id')->limit(10)->get()->map->present(); }
}
