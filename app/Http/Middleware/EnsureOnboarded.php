<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a signed-in user who hasn't set up a companion yet to the setup page.
 * Only applied to the app routes, never to the setup, settings or logout routes.
 */
class EnsureOnboarded
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->onboarded_at === null) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Companion setup required.'], 409)
                : redirect()->route('onboarding');
        }

        return $next($request);
    }
}
