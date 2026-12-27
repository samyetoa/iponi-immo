<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps every account in its own portal: tenants only see the tenant portal,
 * everyone else (administrators, managers, ...) only sees the manager workspace.
 *
 * Inside the manager workspace, zone managers only reach the screens listed in ZONE_MANAGER_ROUTES.
 *
 * Usage: `portal:manager` or `portal:tenant` on a route group.
 */
class EnsurePortalAccess
{
    /**
     * Everything a zone manager may open or do. New manager routes stay closed to them until added here.
     * The controllers limit each of these to the zones they manage.
     */
    private const ZONE_MANAGER_ROUTES = [
        'dashboard',
        'agenda',
        'shops.index', 'shops.show', 'shops.update', 'shops.occupancy.pdf',
        'tenants.index', 'tenants.show', 'tenants.update',
        'leases.index', 'leases.store', 'leases.end',
        'invoices.index', 'invoices.store', 'invoices.pay', 'invoices.payments.store',
        'receipts.index', 'receipts.show',
        'reminders.index',
        'configuration.profile', 'configuration.profile.update', 'configuration.profile.password',
    ];

    public function handle(Request $request, Closure $next, string $portal): Response
    {
        $isTenant = $request->user()?->isTenant() ?? false;

        if ($portal === 'tenant' && ! $isTenant) {
            return redirect()->route('dashboard');
        }

        if ($portal === 'manager' && $isTenant) {
            // Page visits go back to the tenant portal; anything that would change data is refused.
            abort_unless($request->isMethodSafe(), 403);

            return redirect()->route('tenant.dashboard');
        }

        if ($portal === 'manager' && $request->user()?->isZoneManager()) {
            abort_unless($request->routeIs(...self::ZONE_MANAGER_ROUTES), 403);
        }

        return $next($request);
    }
}
