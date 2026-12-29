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
    /** Page lists the browser keeps between visits while they are unchanged (see page()). */
    private const KEPT_LISTS = ['dbZones', 'dbShops', 'dbCollectors', 'dbTenants', 'dbLeases', 'dbInvoices', 'dbReceipts', 'dbIssues', 'dbReminders', 'dbOrders'];

    /**
     * @param  array<string, mixed>  $props
     */
    protected function page(string $component, string $tab, string $role = 'manager', array $props = []): Response
    {
        // The big lists (hundreds of invoices and receipts) are the same on most pages. Each is named by
        // a fingerprint of its content: when the browser already holds that exact list from the page it
        // is on, it says so and the list is not sent again. Any change gives a new name, so a new copy.
        foreach (self::KEPT_LISTS as $name) {
            if (isset($props[$name]) && is_array($props[$name])) {
                $list = $props[$name];
                $props[$name] = Inertia::once(fn () => $list)->as($name.':'.md5(json_encode($list, JSON_THROW_ON_ERROR)));
            }
        }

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
