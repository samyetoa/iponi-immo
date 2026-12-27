<?php

namespace App\Http\Controllers;

use App\Support\Catalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Base controller for the BoutikFlow screens. Every screen is an Inertia page
 * that tells the shared layout which sidebar tab / persona it belongs to.
 */
abstract class BoutikFlowController extends Controller
{
    /**
     * @param  array<string, mixed>  $props
     */
    protected function page(string $component, string $tab, string $role = 'manager', array $props = []): Response
    {
        return Inertia::render($component, [
            'role' => $role,
            'tab' => $tab,
            'filter' => request()->query('filter'),
            ...$props,
        ]);
    }

    /**
     * Everything the manager screens are built from, limited to what the user may see.
     *
     * @return array<string, mixed>
     */
    protected function fullCatalog(Request $request): array
    {
        $user = $request->user();

        return [
            'dbZones' => Catalog::zones($user),
            'dbShops' => Catalog::shops($user),
            'dbCollectors' => Catalog::collectorsFor($user),
            'dbTenants' => Catalog::tenants($user),
            'dbLeases' => Catalog::leases($user),
            'dbInvoices' => Catalog::invoices($user),
            'dbReceipts' => Catalog::receipts($user),
            'dbIssues' => Catalog::issues($user),
        ];
    }
}
