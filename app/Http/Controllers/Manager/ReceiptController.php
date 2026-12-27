<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use App\Support\Catalog;
use Illuminate\Http\Request;
use Inertia\Response;

class ReceiptController extends BoutikFlowController
{
    public function show(Request $request, string $id): Response
    {
        return $this->page('manager/Receipts', 'receipts', props: ['receiptId' => $id, ...$this->catalog($request)]);
    }

    public function index(Request $request): Response
    {
        return $this->page('manager/Receipts', 'receipts', props: $this->catalog($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function catalog(Request $request): array
    {
        $user = $request->user();

        return [
            'dbZones' => Catalog::zones($user),
            'dbShops' => Catalog::shops($user),
            'dbTenants' => Catalog::tenants($user),
            'dbLeases' => Catalog::leases($user),
            'dbInvoices' => Catalog::invoices($user),
            'dbReceipts' => Catalog::receipts($user),
        ];
    }
}
