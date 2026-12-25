<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NeverKeepPages
{
    /**
     * The back button must ask the site again. A page kept by the browser shows the login form to somebody who is
     * logged in, and shows pilgrims to whoever uses the computer after somebody logged out.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
