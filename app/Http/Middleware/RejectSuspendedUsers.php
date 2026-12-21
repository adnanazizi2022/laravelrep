<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RejectSuspendedUsers
{
    public function handle(Request $request, Closure $next): Response
    {
        $authenticatedUser = $request->user(config('fortify.guard', 'web'));

        if ($authenticatedUser !== null) {
            $user = User::query()->find($authenticatedUser->getAuthIdentifier());

            if ($user instanceof User && ($user->isSuspended() || $user->isDeletionPending())) {
                return $this->deny($request);
            }
        } elseif ($request->hasSession() && $request->session()->has('login.id')) {
            $challengedUser = User::query()->find($request->session()->get('login.id'));

            if ($challengedUser instanceof User && ($challengedUser->isSuspended() || $challengedUser->isDeletionPending())) {
                return $this->deny($request);
            }
        }

        return $next($request);
    }

    private function deny(Request $request): Response
    {
        Auth::guard(config('fortify.guard', 'web'))->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $message = 'Your account cannot access this service.';

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $message], Response::HTTP_FORBIDDEN);
        }

        return redirect()
            ->route('login')
            ->with('status', $message);
    }
}
