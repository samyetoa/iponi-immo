<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use App\Support\Catalog;
use Illuminate\Http\Request;
use Inertia\Response;

class ReminderController extends BoutikFlowController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return $this->page('manager/Reminders', 'reminders', props: [
            'dbZones' => Catalog::zones($user),
            'dbShops' => Catalog::shops($user),
            'dbTenants' => Catalog::tenants($user),
            'dbLeases' => Catalog::leases($user),
            'dbInvoices' => Catalog::invoices($user),
            'dbReceipts' => Catalog::receipts($user),
            'dbReminders' => Catalog::reminders($user),
        ]);
    }
}
