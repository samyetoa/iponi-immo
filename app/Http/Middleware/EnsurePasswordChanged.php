<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * A password texted by the app (new account, or reset by an administrator) is temporary: until the user
 * sets their own, every page sends them to their profile to change it. Only the profile page, the routes
 * that save the new password, and signing in or out stay open.
 */
class EnsurePasswordChanged
{
    private const OPEN_ROUTES = [
        'configuration.profile', 'configuration.profile.password',
        'tenant.profile', 'tenant.profile.password',
        'user-password.update',
        'login', 'login.*', 'two-factor.*', 'password.confirm*',
        'logout', 'locale.update',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->must_change_password || $request->routeIs(...self::OPEN_ROUTES)) {
            return $next($request);
        }

        $message = __('Your password is temporary. Choose a new password to continue.');

        if ($request->expectsJson()) {
            abort(403, $message);
        }

        Inertia::flash('toast', ['type' => 'warning', 'message' => $message]);

        return redirect()->route($user->isTenant() ? 'tenant.profile' : 'configuration.profile');
    }
}
