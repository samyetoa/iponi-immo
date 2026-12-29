<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows each page in the user's language: the one saved on their account (any device, after signing in
 * again), else the one last picked on this device (the login page too), else a tenant's notification
 * language, else the app default.
 */
class SetLocale
{
    public const SUPPORTED = ['en', 'fr'];

    /** The cookie that keeps the last language picked on this device, for a year. */
    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $locale = collect([
            $user?->locale,
            $request->cookie(self::COOKIE),
            $request->session()->get('locale'),
            $user?->tenant?->language,
        ])->first(fn ($l) => in_array($l, self::SUPPORTED, true), config('app.locale'));

        app()->setLocale($locale);

        return $next($request);
    }
}
