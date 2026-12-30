<?php

namespace App\Console\Commands;

use App\Services\ActivityLogService;
use App\Services\BillingNotifier;
use App\Services\InvoiceGenerator;
use App\Support\Automation;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class GenerateInvoicesCommand extends Command
{
    protected $signature = 'billing:generate-invoices {--date= : Run as if today were this date (YYYY-MM-DD)}';

    protected $description = 'Issue the invoices that have come due, refresh statuses, and text tenants their invoices and 14-day payment reminders';

    public function handle(InvoiceGenerator $generator, BillingNotifier $notifier, ActivityLogService $activity): int
    {
        $today = $this->option('date') ? Carbon::parse($this->option('date')) : now();

        // Automatic invoicing can be switched off on the Invoices page; statuses are still brought up to date.
        if (Automation::billing()['auto']) {
            $created = $generator->run($today);
        } else {
            $created = [];
            $generator->refreshStatuses($today);
        }

        foreach ($created as $invoice) {
            $invoice->loadMissing('lease.shop', 'lease.tenant');
            $activity->record('invoice.created', "Automatically issued invoice {$invoice->invoice_number} for shop {$invoice->lease->shop->code}", $invoice, [
                'amount_due' => $invoice->amount_due, 'due_date' => $invoice->due_date->toDateString(),
                'period' => $invoice->period_label, 'tenant' => $invoice->lease->tenant->displayName(), 'automatic' => true,
            ]);
        }

        // Tell the tenants: the new invoices first, then the 14-day reminders of whoever still owes money.
        $notices = $notifier->notifyPending($today);
        $reminders = $notifier->sendReminders($today);

        $this->info(count($created)." invoice(s) issued, {$notices} invoice SMS and {$reminders} reminder SMS sent.");

        return self::SUCCESS;
    }
}
