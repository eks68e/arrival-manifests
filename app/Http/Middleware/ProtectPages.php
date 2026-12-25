<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ProtectPages
{
    /**
     * Tell the browser what our pages may do. Only scripts with the number of this one answer run, so a script that
     * somebody smuggles into a name or a file does nothing. No other site can show our pages inside its own.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Str::random(32);
        View::share('nonce', $nonce);
        $response = $next($request);

        $response->headers->add([
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ]);

        // Laravel's own error page for developers needs its scripts. It is never shown when APP_DEBUG is off.
        if (! ($response->isServerError() && config('app.debug'))) {
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'", "script-src 'nonce-{$nonce}'", "style-src 'self' 'unsafe-inline'", "img-src 'self' data:",
                "object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'none'",
            ]));
        }

        return $response;
    }
}
