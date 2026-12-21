<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class RejectSuspendedLogin
{
    public function __construct(private readonly LoginRateLimiter $limiter) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $username = Fortify::username();
        $email = $request->input($username);

        if (! is_string($email) || $email === '') {
            return $next($request);
        }

        return DB::transaction(function () use ($request, $next, $username, $email): mixed {
            $provider = Auth::guard(config('fortify.guard', 'web'))->getProvider();
            $candidate = $provider->retrieveByCredentials([$username => $email]);

            if (! $candidate instanceof User) {
                return $next($request);
            }

            $user = User::query()
                ->whereKey($candidate->getAuthIdentifier())
                ->lockForUpdate()
                ->first();

            if (! $user instanceof User) {
                return $next($request);
            }

            if (! $user->isSuspended() && ! $user->isDeletionPending()) {
                return $next($request);
            }

            if (! is_string($request->input('password'))
                || ! Hash::check($request->input('password'), $user->getAuthPassword())) {
                return $next($request);
            }

            $this->limiter->increment($request);

            throw ValidationException::withMessages([
                $username => [trans('auth.failed')],
            ]);
        });
    }
}
