<?php

use App\Approval\NotAllowedNow;
use App\Http\Middleware\NeverKeepPages;
use App\Http\Middleware\NoteWhoAsks;
use App\Http\Middleware\ProtectPages;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\UsePublicAddress;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend([UsePublicAddress::class, ProtectPages::class]);
        // AuthenticateSession logs a person out everywhere else when the password changes, wherever sessions are kept.
        $middleware->web(append: [AuthenticateSession::class, NoteWhoAsks::class, SetLocale::class, NeverKeepPages::class]);
        // The first page explains the site. Somebody who asks for any other page only has to log in.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('/') ? '/welcome' : '/login');
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(NotAllowedNow::class);
        $exceptions->render(fn (NotAllowedNow $e) => back()->withInput()->withErrors(['action' => $e->getMessage()]));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
