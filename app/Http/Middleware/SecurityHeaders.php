<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $response->headers->add(['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'same-origin']);

        if (app()->isProduction()) {
            $storage = config('kdtc.storage.endpoint');
            $response->headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data: blob: https://i.ytimg.com; media-src 'self' blob: {$storage}; connect-src 'self' {$storage}; frame-src https://www.youtube-nocookie.com https://drive.google.com; style-src 'self' 'unsafe-inline'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
            if ($request->isSecure()) {
                $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
            }
        }
        if ($request->is('api/*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
