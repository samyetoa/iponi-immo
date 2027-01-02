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
        $summary = [[__('Subtotal'), $m($invoice->items->sum('amount') ?: $invoice->amount_due), false]];
        if ($invoice->amount_paid > 0) {
            $summary[] = [__('Amount paid'), '- '.$m($invoice->amount_paid), false];
        }
        $summary[] = [$invoice->balance() > 0 ? __('Balance due') : __('Balance'), $m($invoice->balance()), true];

        $notes = [[__('Payment instructions'), __('Pay by cash to your zone manager, by Mobile Money or by bank transfer. Quote the invoice number :number as the payment reference. A payment receipt is issued automatically as soon as your payment is recorded.', ['number' => $invoice->invoice_number])]];
        $notes[] = [__('Late payment'), __('Invoices are payable by :due. After a grace period of :grace days, a late fee of :penalty% may apply to the outstanding balance. Reminders are sent until the invoice is settled.', ['due' => $invoice->due_date->format('d/m/Y'), 'grace' => $app['grace'], 'penalty' => $app['penalty']])];
        if (($caution = $invoice->cautionAmount()) > 0) {
            $cm = $lease->monthly_rent > 0 ? round($caution / $lease->monthly_rent, 1) + 0 : 0;
            $notes[] = [__('Caution deposit'), trans_choice('This invoice includes a refundable caution of :amount (:count month of rent). It is returned in full when the subscription ends and the shop is left in good condition; the cost of any damage may be deducted.|This invoice includes a refundable caution of :amount (:count months of rent). It is returned in full when the subscription ends and the shop is left in good condition; the cost of any damage may be deducted.', $cm == 1 ? 1 : 2, ['amount' => $m($caution), 'count' => $cm])];
        }
        if ($late > 0) {
            $notes[] = [__('Overdue notice'), trans_choice('This invoice is :count day past due. Please settle the remaining balance of :amount as soon as possible.|This invoice is :count days past due. Please settle the remaining balance of :amount as soon as possible.', $late, ['amount' => $m($invoice->balance())])];
        }

        return DocumentPdf::render([[
            'doc' => 'invoice', 'title' => __('INVOICE'), 'number' => $invoice->invoice_number,
            'badge' => [mb_strtoupper(__($status)), match ($status) {
                'Paid' => 'green', 'Partial', 'Due Soon' => 'amber', default => 'red'
            }],
            'meta' => array_values(array_filter([
                [__('Issue date'), $invoice->created_at?->format('d/m/Y')],
                [__('Due date'), $invoice->due_date->format('d/m/Y')],
                [__('Billing period'), $invoice->period_label],
                [__('Amount due'), $m($invoice->amount_due)],
            ], fn ($r) => $r[1])),
            'from' => ['name' => $app['company'], 'lines' => array_values(array_filter([__('Zone: :name', ['name' => $shop->zone->name]), $invoice->creator ? __('Issued by :name', ['name' => $invoice->creator->name]) : __('Issued automatically')]))],
            'to' => ['heading' => __('Bill to'), 'name' => $tenant->displayName(), 'lines' => array_values(array_filter([
                $tenant->user?->email, $tenant->user?->phone,
                ($tenant->category ? $tenant->category.' · ' : '').($tenant->joinedUnknown() ? __('Before Iponi Immo') : __('Customer since :date', ['date' => $tenant->joined_date?->format('m/Y') ?? '-'])),
            ]))],
            'facts' => [
                [__('Shop'), $shop->code], [__('Lease term'), $lease->startLabel('d/m/y').' - '.$lease->end_date->format('d/m/y')],
                [__('Surface'), $shop->area_sqm.' m2'], [__('Billing cycle'), __(ucfirst((string) ($lease->billing_cycle->value ?? $lease->billing_cycle)))], [__('Monthly rent'), $m($lease->monthly_rent)],
            ],
            'columns' => [[__('#'), 0.5, 'left'], [__('Description'), 5, 'left'], [__('Qty'), 0.8, 'right'], [__('Unit price'), 2, 'right'], [__('Amount'), 2, 'right']],
            'rows' => $rows,
            'summary' => $summary,
            'sections' => [DocumentPdf::paymentsSection($invoice, $m), DocumentPdf::openInvoicesSection($tenant, $invoice->id, $m)],
            'notes' => $notes,
            'signatures' => [__('Issued by'), __('Received by tenant')],
        ]]);
    }
}
