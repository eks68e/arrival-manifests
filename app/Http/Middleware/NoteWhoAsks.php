<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class NoteWhoAsks
{
    /** Every line in the log says which request, account and office it belongs to, also from a job this request starts. Never a name. */
    public function handle(Request $request, Closure $next): Response
    {
        Context::add('request_id', (string) Str::uuid());

        if ($user = $request->user()) {
            Context::add(['user_id' => $user->id, 'office_id' => $user->office_id]);
        }

        return $next($request);
    }
}
