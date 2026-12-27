<?php

namespace App\Services;

use App\Models\Invoice;
use App\Support\DocumentPdf;

/** The PDF of one invoice, drawn with the invoice template chosen in Settings > PDF templates. */
class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing('lease.shop.zone', 'lease.tenant.user', 'items', 'receipts', 'creator');
        $lease = $invoice->lease;
        $tenant = $lease->tenant;
        $shop = $lease->shop;
        ['app' => $app] = DocumentPdf::settings();
        $cur = $app['currency'];
        $m = fn (int|float $n) => DocumentPdf::money($n, $cur);
        $status = $invoice->status->value;
        $late = $invoice->daysLate();

        $rows = $invoice->items->map(fn ($i, $k) => [(string) ($k + 1), (string) $i->description, '1', $m($i->amount), $m($i->amount)])->all();
        $summary = [['Subtotal', $m($invoice->items->sum('amount') ?: $invoice->amount_due), false]];
        if ($invoice->amount_paid > 0) {
            $summary[] = ['Amount paid', '- '.$m($invoice->amount_paid), false];
        }
        $summary[] = [$invoice->balance() > 0 ? 'Balance due' : 'Balance', $m($invoice->balance()), true];

        $notes = [['Payment instructions', 'Pay by cash to your zone manager, by Mobile Money or by bank transfer. Quote the invoice number '.$invoice->invoice_number.' as the payment reference. A payment receipt is issued automatically as soon as your payment is recorded.']];
        $notes[] = ['Late payment', 'Invoices are payable by '.$invoice->due_date->format('d/m/Y').'. After a grace period of '.$app['grace'].' days, a late fee of '.$app['penalty'].'% may apply to the outstanding balance. Reminders are sent until the invoice is settled.'];
        if (($caution = $invoice->cautionAmount()) > 0) {
            $cm = $lease->monthly_rent > 0 ? round($caution / $lease->monthly_rent, 1) + 0 : 0;
            $notes[] = ['Caution deposit', 'This invoice includes a refundable caution of '.$m($caution).' ('.$cm.' month'.($cm == 1 ? '' : 's').' of rent). It is returned in full when the subscription ends and the shop is left in good condition; the cost of any damage may be deducted.'];
        }
        if ($late > 0) {
            $notes[] = ['Overdue notice', 'This invoice is '.$late.' day'.($late > 1 ? 's' : '').' past due. Please settle the remaining balance of '.$m($invoice->balance()).' as soon as possible.'];
        }

        return DocumentPdf::render([[
            'doc' => 'invoice', 'title' => 'INVOICE', 'number' => $invoice->invoice_number,
            'badge' => [strtoupper($status), match ($status) { 'Paid' => 'green', 'Partial', 'Due Soon' => 'amber', default => 'red' }],
            'meta' => array_values(array_filter([
                ['Issue date', $invoice->created_at?->format('d/m/Y')],
                ['Due date', $invoice->due_date->format('d/m/Y')],
                ['Billing period', $invoice->period_label],
                ['Amount due', $m($invoice->amount_due)],
            ], fn ($r) => $r[1])),
            'from' => ['name' => $app['company'], 'lines' => array_values(array_filter(['Zone: '.$shop->zone->name, $invoice->creator ? 'Issued by '.$invoice->creator->name : 'Issued automatically']))],
            'to' => ['heading' => 'Bill to', 'name' => $tenant->business_name, 'lines' => array_values(array_filter([
                $tenant->contact_name ? 'Attn: '.$tenant->contact_name : null, $tenant->user?->email, $tenant->user?->phone,
                ($tenant->category ? $tenant->category.' · ' : '').'Customer since '.($tenant->joined_date?->format('m/Y') ?? '-'),
            ]))],
            'facts' => [
                ['Shop', $shop->code], ['Lease term', $lease->start_date->format('d/m/y').' - '.$lease->end_date->format('d/m/y')],
                ['Surface', $shop->area_sqm.' m2'], ['Billing cycle', ucfirst((string) ($lease->billing_cycle->value ?? $lease->billing_cycle))], ['Monthly rent', $m($lease->monthly_rent)],
            ],
            'columns' => [['#', 0.5, 'left'], ['Description', 5, 'left'], ['Qty', 0.8, 'right'], ['Unit price', 2, 'right'], ['Amount', 2, 'right']],
            'rows' => $rows,
            'summary' => $summary,
            'sections' => [DocumentPdf::paymentsSection($invoice, $m), DocumentPdf::openInvoicesSection($tenant, $invoice->id, $m)],
            'notes' => $notes,
            'signatures' => ['Issued by', 'Received by tenant'],
        ]]);
    }
}
