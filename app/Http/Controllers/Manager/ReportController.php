<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use App\Support\Catalog;
use Illuminate\Http\Request;
use Inertia\Response;

class ReportController extends BoutikFlowController
{
    public function show(Request $request, string $kind): Response
    {
        abort_unless(in_array($kind, ['collection', 'aging', 'statement'], true), 404);

        $user = $request->user();

        return $this->page('manager/Report', 'rep-'.$kind, props: [
            'kind' => $kind,
            'dbZones' => Catalog::zones($user),
            'dbShops' => Catalog::shops($user),
            'dbTenants' => Catalog::tenants($user),
            'dbLeases' => Catalog::leases($user),
            'dbInvoices' => Catalog::invoices($user),
            'dbReceipts' => Catalog::receipts($user),
        ]);
    }
}
