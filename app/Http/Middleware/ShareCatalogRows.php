<?php

namespace App\Http\Middleware;

use App\Support\Catalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages build several lists (shops, leases, invoices...) that name the same zones, shops and tenants.
 * On a read-only request, read each of those rows once and share it between the lists, and reuse
 * the lists cached by an earlier page while the data has not changed (see Catalog::cached()).
 *
 * After a request that wrote to the database, the tables it wrote are marked changed before the
 * response leaves, so the page the browser loads next rebuilds the lists made from them.
 */
class ShareCatalogRows
{
    public function handle(Request $request, Closure $next): Response
    {
        // Saves made before this request in the same process (a queued job, a test) count too.
        if (Catalog::hasUnpublishedWrites()) {
            Catalog::changed();
        }

        $response = $request->isMethodSafe()
            ? Catalog::remembering(fn () => $next($request))
            : $next($request);

        // Tables this request wrote (saves, bulk updates alike): lists built from them are out of date.
        if (Catalog::hasUnpublishedWrites()) {
            Catalog::changed();
        }

        return $response;
    }
}
