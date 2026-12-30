<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses staff whose role lacks a permission (Users & User Roles > Roles & permissions).
 *
 * Usage: `permission:View reports` on a route or route group.
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        abort_unless($request->user()?->hasPermission($permission) ?? false, 403);

        return $next($request);
    }
}
