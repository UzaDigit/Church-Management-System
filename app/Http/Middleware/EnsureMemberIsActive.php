<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Waiting, suspended and "must change password" accounts cannot use the member area. */
class EnsureMemberIsActive
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()->isActive(), 403, __('Your membership is not active yet.'));
        abort_if($request->user()->must_change_password, 403, __('Change your temporary password first.'));

        return $next($request);
    }
}
