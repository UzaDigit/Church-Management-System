<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $response->headers->add(['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'same-origin']);

        if (config('kdtc.test_site')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        if (app()->isProduction()) {
            $storage = config('kdtc.storage.endpoint');
            $response->headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data: blob: https://i.ytimg.com {$storage}; media-src 'self' blob: {$storage}; connect-src 'self' wss://{$request->getHttpHost()} {$storage}; frame-src https://www.youtube-nocookie.com https://drive.google.com; style-src 'self' 'unsafe-inline'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
            if ($request->isSecure()) {
                $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
            }
        }
        // Pictures and files of the chat say themselves how long they may be kept on the phone.
        if ($request->is('api/*') && ! ($request->is('api/chat/files/*', 'api/chat/*/picture', 'api/chat/people/*/photo') && $response->getStatusCode() < 400)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        $this->finish($request, $response);

        return $response;
    }

    /**
     * Emails, link previews and phone alerts are made after the answer. The browser only stops waiting when it knows how long the answer is,
     * and Apache cannot know that when it does the compression itself. So data is compressed here.
     */
    private function finish(Request $request, $response): void
    {
        if (! $response instanceof JsonResponse || $request->isMethod('HEAD')) {
            return;
        }
        $body = $response->getContent();
        if (strlen($body) > 1000 && in_array('gzip', $request->getEncodings(), true)) {
            $response->setContent($body = gzencode($body, 5));
            $response->headers->set('Content-Encoding', 'gzip');
        }
        $response->headers->set('Vary', 'Accept-Encoding', false);
        $response->headers->set('Content-Length', (string) strlen($body));
        function_exists('apache_setenv') && apache_setenv('no-gzip', '1');
    }
}
