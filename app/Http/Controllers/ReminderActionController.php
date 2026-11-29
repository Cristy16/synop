<?php

namespace App\Http\Controllers;

use App\Actions\Notifications\HandleReminder;
use App\Models\ReminderLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The Done / Snooze buttons on a reminder push (D-075). The service worker calls
 * these signed links; the signature (checked by the `signed` middleware) is what
 * says which reminder, so no login session is needed. The work is in HandleReminder.
 */
class ReminderActionController extends Controller
{
    public function done(Request $request, int $log, HandleReminder $handle): JsonResponse
    {
        return $this->run($request, $log, 'done', $handle);
    }

    public function snooze(Request $request, int $log, HandleReminder $handle): JsonResponse
    {
        return $this->run($request, $log, 'snooze', $handle);
    }

    /**
     * @param  'done'|'snooze'  $action
     */
    private function run(Request $request, int $id, string $action, HandleReminder $handle): JsonResponse
    {
        // The one place that reads a reminder without the owner scope (no one is logged in),
        // so the signature is checked here too, not only by the route's `signed` middleware.
        abort_unless($request->hasValidRelativeSignature(), 403);

        // Look the reminder up by its signed id, then act as its owner.
        $log = ReminderLog::query()->withoutGlobalScope('user')->findOrFail($id);
        $user = User::findOrFail($log->user_id);

        $previous = Auth::user();
        Auth::setUser($user);

        try {
            $handle->handle($user, $log, $action);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->first()], 422);
        } finally {
            $previous === null ? Auth::forgetUser() : Auth::setUser($previous);
        }

        return response()->json(['ok' => true]);
    }
}
