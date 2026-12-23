<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public const LOCALES = ['en' => 'English', 'ar' => 'العربية'];

    /** Use the language the person chose, otherwise the one their browser prefers. */
    public function handle(Request $request, Closure $next): Response
    {
        $chosen = $request->session()->get('locale') ?? '';

        app()->setLocale(isset(self::LOCALES[$chosen]) ? $chosen : $request->getPreferredLanguage(array_keys(self::LOCALES)));

        return $next($request);
    }
}
