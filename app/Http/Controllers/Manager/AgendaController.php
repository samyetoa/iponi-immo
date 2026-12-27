<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use App\Models\CommissionPayment;
use App\Support\Catalog;
use Illuminate\Http\Request;
use Inertia\Response;

class AgendaController extends BoutikFlowController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return $this->page('manager/Agenda', 'agenda', props: [
            // Commission paid to administrators: one event per payment action (admins only).
            'commissionPayments' => $user->isAdministrator() ? $this->commissionEvents() : [],
            'dbZones' => Catalog::zones($user),
            'dbShops' => Catalog::shops($user),
            'dbTenants' => Catalog::tenants($user),
            'dbLeases' => Catalog::leases($user),
            'dbInvoices' => Catalog::invoices($user),
            'dbReceipts' => Catalog::receipts($user),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function commissionEvents(): array
    {
        return CommissionPayment::with('payer')->orderBy('id')->get()
            ->groupBy(fn (CommissionPayment $p) => $p->batch ?? 'p'.$p->id)
            ->map(fn ($g, $key) => [
                'id' => (string) $key,
                'date' => $g->first()->paid_at->toDateString(),
                'amount' => (int) $g->sum('amount'),
                'months' => $g->pluck('month')->sort()->values()->all(),
                'by' => $g->first()->payer?->name,
            ])->values()->all();
    }
}
