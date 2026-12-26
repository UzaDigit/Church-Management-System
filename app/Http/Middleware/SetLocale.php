<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        app()->setLocale($request->header('X-Locale') === 'en' || $request->query('lang') === 'en' ? 'en' : 'sw');

        return $next($request);
    }
}
