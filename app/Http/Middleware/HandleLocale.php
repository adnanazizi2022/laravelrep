<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HandleLocale
{
    /**
     * Set the application locale from the signed-in user's preference or the guest session.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $supportedLocales = config('locales.supported');
        $defaultLocale = config('locales.default');
        $locale = $request->user()->locale ?? $request->session()->get('locale');

        if (! is_string($locale) || ! in_array($locale, $supportedLocales, true)) {
            $locale = is_string($defaultLocale) && in_array($defaultLocale, $supportedLocales, true)
                ? $defaultLocale
                : 'en';
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
