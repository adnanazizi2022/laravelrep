<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class HoldPasskeyLoginTransaction
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('passkey.login')) {
            return $next($request);
        }

        return DB::transaction(fn (): Response => $next($request));
    }
}
