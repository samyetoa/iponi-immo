<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Enums\ShopStatus;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Shop;
use App\Support\Automation;
use App\Support\Sequence;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bills subscriptions automatically.
 *
 * A lease is billed one cycle at a time (1, 3 or 12 months). The first invoice covers the month the lease starts;
 * each next invoice starts the day after the previous one's period ends. An invoice is issued on the lease's billing
 * day (the day of the month it started, at most the 28th) of the first month of its period, and is due
 * a few days later ("Due in" on the Invoices page, GRACE_DAYS unless changed). Running this late (the server was off for days) catches up on every missed invoice.
 *
 * Safe to run any number of times: a period is never billed twice (unique lease + period start).
 */
class InvoiceGenerator
{
    public const GRACE_DAYS = 5;

    /**
     * Issue every invoice that has come due for every active lease, then refresh the statuses.
     *
     * @return list<Invoice> the invoices created
     */
    public function run(?CarbonInterface $today = null): array
    {
        $today = $this->day($today);
        $created = [];

        Lease::active()->with('shop', 'tenant')->whereDate('start_date', '<=', $today)->orderBy('id')
            ->each(function (Lease $lease) use ($today, &$created) {
                array_push($created, ...$this->generateFor($lease, $today));
            });

        $this->refreshStatuses($today);

        return $created;
    }

    /**
     * Issue the invoices that have come due for one lease, oldest first.
     *
     * @return list<Invoice>
     */
    public function generateFor(Lease $lease, ?CarbonInterface $today = null): array
    {
        $today = $this->day($today);
        $created = [];

        while ($invoice = $this->issueNext($lease, $today)) {
            $created[] = $invoice;
        }

        return $created;
    }

    /**
     * Put every invoice not yet marked Paid in the right status for the day (Paid, Due Soon, Partial or Overdue),
     * then update the status of the shops. Paid invoices are left alone.
     *
     * @return int invoices whose status changed
     */
    public function refreshStatuses(?CarbonInterface $today = null): int
    {
        $today = $this->day($today);
        $changed = 0;

        Invoice::where('status', '!=', InvoiceStatus::Paid->value)->orderBy('id')->each(function (Invoice $invoice) use ($today, &$changed) {
            $status = match (true) {
                $invoice->amount_paid >= $invoice->amount_due => InvoiceStatus::Paid,
                $invoice->due_date->lte($today) => InvoiceStatus::Overdue,
                $invoice->amount_paid > 0 => InvoiceStatus::Partial,
                default => InvoiceStatus::DueSoon,
            };

            if ($invoice->status !== $status) {
                $invoice->update(['status' => $status]);
                $changed++;
            }
        });

        // A shop whose invoices were all paid since the last run is back to "paid" too.
        Shop::whereIn('id', Lease::active()->pluck('shop_id'))->each(fn (Shop $shop) => $this->syncShopStatus($shop, $today));

        return $changed;
    }

    /** The shop's status follows its unpaid invoices: paid, due soon or overdue. */
    public function syncShopStatus(Shop $shop, ?CarbonInterface $today = null): void
    {
        $today = $this->day($today);
        $unpaid = Invoice::whereHas('lease', fn ($q) => $q->where('shop_id', $shop->id))->whereColumn('amount_paid', '<', 'amount_due')->get();

        $status = match (true) {
            $unpaid->isEmpty() => ShopStatus::Paid,
            $unpaid->contains(fn (Invoice $i) => $i->due_date->lte($today)) => ShopStatus::Overdue,
            default => ShopStatus::DueSoon,
        };

        if ($shop->status !== $status) {
            $shop->update(['status' => $status]);
        }
    }

    /** The day a lease's invoices are issued: its start day, at most the 28th so every month has it. */
    public static function billingDay(Lease $lease): int
    {
        return min($lease->start_date->day, 28);
    }

    /** Label such as "December 2026 Rent", "Oct – Dec 2026 Rent" or "Nov 2026 – Jan 2027 Rent". */
    public static function periodLabel(CarbonInterface $start, int $months): string
    {
        if ($months === 1) {
            return $start->format('F Y').' Rent';
        }

        $end = $start->copy()->addMonthsNoOverflow($months - 1);

        return ($start->year === $end->year ? $start->format('M') : $start->format('M Y'))." – {$end->format('M Y')} Rent";
    }

    /** Create the next invoice of the lease if its issue date has come, else null. */
    private function issueNext(Lease $lease, CarbonInterface $today): ?Invoice
    {
        return DB::transaction(function () use ($lease, $today): ?Invoice {
            // Lock the lease so two runs at once cannot bill the same period.
            $locked = Lease::with('shop')->whereKey($lease->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== LeaseStatus::Active) {
                return null;
            }

            $last = $locked->invoices()->orderByDesc('period_end')->first();
            $start = $last ? $last->period_end->copy()->addDay()->startOfMonth() : $locked->start_date->copy()->startOfMonth();
            // An existing tenant (from before the app) has settled up to billed_until: bill from the month after it.
            if ($locked->billed_until && $start->lte($locked->billed_until)) {
                $start = $locked->billed_until->copy()->addDay()->startOfMonth();
            }
            $months = $locked->billing_cycle->months();

            // A tenant from before the app stays until the subscription is ended: the typed end of lease does not stop billing.
            if ($locked->billed_until === null && $start->gt($locked->end_date)) {
                return null;
            }

            $issued = $start->copy()->day(self::billingDay($locked))->max($locked->start_date);
            if ($issued->gt($today)) {
                return null;
            }

            $due = $issued->copy()->addDays(Automation::billing()['dueInDays']);
            $label = self::periodLabel($start, $months);
            $number = Sequence::invoiceNumber((int) $issued->format('Y'));

            $invoice = new Invoice([
                'slug' => 'inv-'.Str::after($number, 'INV-'), 'invoice_number' => $number, 'lease_id' => $locked->id,
                'period_start' => $start, 'period_end' => $start->copy()->addMonthsNoOverflow($months)->subDay(),
                'period_label' => $label, 'due_date' => $due, 'amount_due' => $locked->cycleAmount(), 'amount_paid' => 0,
                'status' => $due->lte($today) ? InvoiceStatus::Overdue : InvoiceStatus::DueSoon, 'created_by' => null,
            ]);
            $invoice->created_at = $invoice->updated_at = $issued;
            $invoice->save();

            $invoice->items()->create([
                'description' => "Base Rent — Shop {$locked->shop->code} (".($months === 1 ? $start->format('F Y') : $label).')',
                'amount' => $invoice->amount_due,
            ]);

            return $invoice;
        });
    }

    private function day(?CarbonInterface $date): CarbonInterface
    {
        return ($date ?? now())->copy()->startOfDay();
    }
}
