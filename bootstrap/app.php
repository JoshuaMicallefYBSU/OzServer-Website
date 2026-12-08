<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Signing in is through OzSystems, as on OzBays: anyone already signed in there is signed in here
        // without being asked (SilentSignIn), and is signed out here when OzSystems ends their session.
        $middleware->web(append: [
            \App\Http\Middleware\CompressResponse::class,
            \App\Http\Middleware\EnsureOzSystemsSession::class,
            \App\Http\Middleware\SilentSignIn::class,
        ]);
        $middleware->alias(['visit' => \App\Http\Middleware\RecordPageVisit::class]);
        $middleware->redirectGuestsTo(fn () => route('auth.sso.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
