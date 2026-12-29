<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deactivated account is signed out on its next request, whether it came in through a session that was
 * already open or a "remember me" cookie: deactivating someone takes effect at once, not when they log out.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Strictly false: a user built in memory before the column default is read has no value yet.
        if ($user && $user->active === false) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(403, __('This account has been deactivated.'));
            }

            return redirect()->route('login')->withErrors(['phone' => __('This account has been deactivated.')]);
        }

        return $next($request);
    }
}
