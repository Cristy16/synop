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

        // Reminder Done / Snooze links come from the service worker with no CSRF token;
        // they're signed instead (D-075). Nothing else is exempt.
        $middleware->validateCsrfTokens(except: ['reminders/*']);

        // A tunnel on this computer (cloudflared/ngrok, for phone testing) serves the app over
        // https. Trust its forwarded client address and scheme, only from this machine.
        // Never X-Forwarded-Host: a visitor can send their own, and it would end up in
        // password-reset links (D-057). The tunnel's real address arrives in the Host header.
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
