<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UsePublicAddress
{
    /**
     * In GitHub Codespaces the browser opens an https address while PHP only sees "localhost", so links would be wrong.
     * The address comes from our own settings and never from a header, which a visitor could write.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $address = parse_url((string) config('app.public_url'));

        if (isset($address['host'], $address['scheme'])) {
            $isSecure = $address['scheme'] === 'https';
            $port = $address['port'] ?? ($isSecure ? 443 : 80);

            $request->server->set('HTTPS', $isSecure ? 'on' : 'off');
            $request->server->set('SERVER_PORT', $port);
            $request->headers->set('HOST', $address['host'].(isset($address['port']) ? ":{$port}" : ''));
        }

        return $next($request);
    }
}
