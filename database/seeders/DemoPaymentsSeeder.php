<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Reminder;
use App\Models\User;
use App\Services\BillingNotifier;
use App\Services\InvoiceGenerator;
use App\Services\Sms\SmsSender;
use App\Support\Sequence;
use Illuminate\Database\Seeder;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Demo invoices, payments and receipts (needs the leases seeder).
 *
 * The invoices are the ones the scheduler would have issued: the lease dates are replayed day by day from the first
 * subscription to today, so every subscription has one invoice per billing cycle since it started. Each lease then
 * follows a payment habit (see HABITS) so the invoices page shows a realistic mix of paid, partial, due soon and
 * overdue invoices, with different amounts of late days. The invoice SMS and the reminders every 14 days are the ones
 * BillingNotifier would have sent (nothing is really sent). Re-running replaces the invoices of the demo leases.
 */
class DemoPaymentsSeeder extends Seeder
{
    /**
     * good      pays every invoice in full, a few days after it is issued
     * pending   like good, but the latest invoice is still waiting for its payment
     * late      pays in full, but 3 to 20 days after the due date (sometimes in two instalments)
     * partial   like good, but the latest invoice is only partly paid
     * behind:N  the last N invoices are unpaid (the oldest of them partly paid when N is 2 or more)
     *
     * @var array<string, string>
     */
    private const HABITS = [
        'B-104' => 'good', 'B-105' => 'partial', 'B-106' => 'good', 'B-107' => 'late', 'B-108' => 'good',
        'A-01' => 'late', 'B-06' => 'good', 'A-13' => 'good', 'A-02' => 'behind:3', 'A-03' => 'good',
        'B-09' => 'partial', 'A-04' => 'partial', 'B-07' => 'late', 'B-02' => 'behind:1', 'A-06' => 'good',
        'A-07' => 'behind:2', 'A-08' => 'late', 'B-10' => 'good', 'B-03' => 'good', 'A-10' => 'good',
        'B-04' => 'behind:1', 'B-01' => 'good', 'A-11' => 'pending',
    ];

    private const BANKS = ['SGBC', 'AFRILAND', 'ECOBANK', 'UBA', 'BICEC'];

    public function run(): void
    {
        $this->call(DemoLeasesSeeder::class);

        $generator = app(InvoiceGenerator::class);
        $today = now()->startOfDay();
        $admin = User::where('email', 'admin@boutikflow.cm')->value('id');

        $leases = Lease::active()->with('shop', 'tenant.user')->orderBy('id')->get()
            ->filter(fn (Lease $l) => isset(self::HABITS[$l->shop->code]))->values();

        $this->wipe($leases);

        // Replay the calendar: on each lease's billing day the scheduler issues the invoice that has come due.
        for ($day = $leases->min('start_date')->startOfDay(); $day->lte($today); $day = $day->addDay()) {
            foreach ($leases as $lease) {
                if ($lease->start_date->lte($day) && InvoiceGenerator::billingDay($lease) === $day->day) {
                    $generator->generateFor($lease, $day);
                }
            }
        }
        $generator->run($today);

        // Plan every payment first, then live the calendar again day by day: that day's payments are recorded (so
        // receipt numbers follow the dates), then the scheduler's SMS run: invoice notices, then 14-day reminders.
        $plan = [];
        foreach ($leases as $lease) {
            mt_srand(crc32($lease->shop->code));
            array_push($plan, ...$this->plan($lease, $lease->invoices()->orderBy('period_start')->get(), $today));
        }
        usort($plan, fn ($a, $b) => $a['paid_at']->getTimestamp() <=> $b['paid_at']->getTimestamp());
        $byDay = collect($plan)->groupBy(fn ($e) => $e['paid_at']->toDateString());

        // The SMS go nowhere here: only the log of what would have been sent (invoices.notified_at, reminders) is kept.
        $notifier = new BillingNotifier(new class implements SmsSender
        {
            public function send(string $phone, string $message): void {}
        });

        mt_srand(2026);
        for ($day = $leases->min('start_date')->startOfDay(); $day->lte($today); $day = $day->addDay()) {
            foreach ($byDay->get($day->toDateString(), []) as $entry) {
                $this->record($entry['invoice_id'], $entry['amount'], $entry['paid_at'], $admin);
            }
            $notifier->notifyPending($day);
            $notifier->sendReminders($day);
        }

        // The history above is not news: the bell starts empty of unread notifications.
        \Illuminate\Support\Facades\DB::table('notifications')->whereNull('read_at')->update(['read_at' => now()]);

        $generator->refreshStatuses($today);
    }

    /**
     * What this lease's tenant paid, according to their habit: a list of [invoice id, amount, when].
     *
     * @param  \Illuminate\Support\Collection<int, Invoice>  $invoices
     * @return list<array{invoice_id: int, amount: int, paid_at: CarbonInterface}>
     */
    private function plan(Lease $lease, $invoices, CarbonInterface $today): array
    {
        [$habit, $n] = array_pad(explode(':', self::HABITS[$lease->shop->code]), 2, 0);
        $n = (int) $n;
        $count = $invoices->count();
        $plan = [];

        $pay = function (Invoice $invoice, int $amount, CarbonInterface $when) use (&$plan, $today): bool {
            $when = $when->copy()->setTime(mt_rand(8, 17), mt_rand(0, 59));
            if ($when->gt(now()) || $when->copy()->startOfDay()->gt($today)) {
                return false; // that day has not come yet
            }
            $plan[] = ['invoice_id' => $invoice->id, 'amount' => $amount, 'paid_at' => $when];

            return true;
        };

        foreach ($invoices as $index => $invoice) {
            $issued = $invoice->created_at->copy()->startOfDay();
            $isLatest = $index === $count - 1;
            $full = $invoice->amount_due;

            switch (true) {
                case $habit === 'behind' && $index >= $count - $n:
                    // Oldest of several unpaid invoices: the tenant paid a part, then stopped.
                    if ($n >= 2 && $index === $count - $n) {
                        $pay($invoice, (int) (round($full * mt_rand(30, 60) / 100 / 5000) * 5000), $issued->copy()->addDays(mt_rand(2, 6)));
                    }
                    break;

                case $habit === 'pending' && $isLatest:
                    break;

                case $habit === 'partial' && $isLatest:
                    $pay($invoice, (int) (round($full * mt_rand(35, 65) / 100 / 5000) * 5000), $issued->copy()->addDays(mt_rand(1, 6)));
                    break;

                case $habit === 'late':
                    $when = $invoice->due_date->copy()->addDays(mt_rand(3, 20));
                    if (mt_rand(1, 100) <= 35) {
                        $first = (int) (round($full * 0.6 / 5000) * 5000);
                        $pay($invoice, $first, $issued->copy()->addDays(mt_rand(2, 5)));
                        $pay($invoice, $full - $first, $when);
                    } else {
                        $pay($invoice, $full, $when);
                    }
                    break;

                default: // good, and the older invoices of every other habit
                    $pay($invoice, $full, $issued->copy()->addDays(mt_rand(0, 4)));
            }
        }

        return $plan;
    }

    /** Record one payment and its receipt, the way InvoiceController does. */
    private function record(int $invoiceId, int $amount, CarbonInterface $paidAt, ?int $admin): void
    {
        $invoice = Invoice::with('lease.shop.zone', 'lease.tenant.user')->findOrFail($invoiceId);
        $previous = $invoice->balance();
        $applied = min($previous, $amount);
        if ($applied <= 0) {
            return;
        }

        $method = [PaymentMethod::BankTransfer, PaymentMethod::MobileMoney, PaymentMethod::MobileMoney, PaymentMethod::Cash][mt_rand(0, 3)];
        $reference = match ($method) {
            PaymentMethod::BankTransfer => 'VIR-'.self::BANKS[mt_rand(0, count(self::BANKS) - 1)].'-'.mt_rand(10000, 99999),
            PaymentMethod::MobileMoney => (mt_rand(0, 1) ? 'OM-' : 'MOMO-').$paidAt->format('Ymd').'-'.mt_rand(1000, 9999),
            PaymentMethod::Cash => 'CASH-'.mt_rand(100000, 999999),
        };
        $phone = $method === PaymentMethod::MobileMoney ? $invoice->lease->tenant->user->phone : null;
        // Mobile money is often paid by the tenant themselves, with no staff member involved.
        $by = $method === PaymentMethod::MobileMoney && mt_rand(0, 1) ? null : $admin;

        DB::transaction(function () use ($invoice, $applied, $previous, $method, $reference, $phone, $paidAt, $by) {
            $invoice->update(['amount_paid' => $invoice->amount_paid + $applied]);

            $payment = new Payment([
                'tenant_id' => $invoice->lease->tenant_id, 'amount' => $applied, 'payment_method' => $method,
                'reference_id' => $reference, 'payer_phone' => $phone, 'paid_at' => $paidAt, 'recorded_by' => $by,
            ]);
            $payment->created_at = $payment->updated_at = $paidAt;
            $payment->save();

            $receipt = new Receipt([
                'receipt_number' => Sequence::receiptNumber((int) $paidAt->format('Y')), 'payment_id' => $payment->id, 'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number, 'shop_code' => $invoice->lease->shop->code,
                'zone_name' => $invoice->lease->shop->zone->name,
                'tenant_business_name' => $invoice->lease->tenant->business_name,
                'tenant_contact_name' => $invoice->lease->tenant->contact_name,
                'period_label' => $invoice->period_label, 'amount_paid' => $applied, 'previous_balance' => $previous,
                'remaining_balance' => $previous - $applied, 'payment_method' => $method, 'reference_id' => $reference,
                'payer_phone' => $phone, 'paid_at' => $paidAt, 'issued_by' => $by,
            ]);
            $receipt->created_at = $receipt->updated_at = $paidAt;
            $receipt->save();
        });
    }

    /**
     * Remove the invoices (and what hangs on them) of the demo leases, then restart the numbering after whatever else exists.
     *
     * @param  \Illuminate\Support\Collection<int, Lease>  $leases
     */
    private function wipe($leases): void
    {
        $invoiceIds = Invoice::whereIn('lease_id', $leases->pluck('id'))->pluck('id');
        $paymentIds = Receipt::whereIn('invoice_id', $invoiceIds)->pluck('payment_id');

        Reminder::whereIn('invoice_id', $invoiceIds)->delete();
        Receipt::whereIn('invoice_id', $invoiceIds)->delete();
        Payment::whereIn('id', $paymentIds)->delete();
        Invoice::whereIn('id', $invoiceIds)->delete(); // its items go with it

        foreach (['invoice' => Invoice::pluck('invoice_number'), 'receipt' => Receipt::pluck('receipt_number')] as $name => $numbers) {
            $last = [];
            foreach ($numbers as $number) {
                if (preg_match('/-(\d{4})-(\d+)$/', $number, $m)) {
                    $last[(int) $m[1]] = max($last[(int) $m[1]] ?? 0, (int) $m[2]);
                }
            }
            DB::table('sequences')->where('name', $name)->delete();
            foreach ($last as $year => $value) {
                DB::table('sequences')->insert(['name' => $name, 'year' => $year, 'next_value' => $value + 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
}
