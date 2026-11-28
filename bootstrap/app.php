<?php

use App\Http\Middleware\EnsureOnboarded;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SecurityHeaders::class]);

        // App pages wait until the user has set up (or skipped) a companion (Phase 10).
        $middleware->alias(['onboarded' => EnsureOnboarded::class]);

        // A tunnel on this computer (cloudflared/ngrok, for phone testing) serves the app over
        // https and passes the original scheme/host in X-Forwarded-* headers. Trust those
        // headers only from this machine, never from anyone else.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
