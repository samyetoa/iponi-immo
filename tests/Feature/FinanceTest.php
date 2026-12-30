<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Reminder;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Database\Seeders\DemoPaymentsSeeder;
use Database\Seeders\DemoRemindersSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SeedsDatabaseOncePerClass;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use SeedsDatabaseOncePerClass;

    protected string $seeder = DemoPaymentsSeeder::class;

    /**
     * The demo data replays the calendar up to today, so freeze a day that has every invoice status:
     * a part-paid invoice only shows as Partial until its due date (B-105 is due on the 25th).
     */
    protected string $seedAt = '2026-12-24 12:00';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
    }

    /** The oldest invoice of a shop that still has a balance. */
    private function unpaidInvoice(string $shopCode): Invoice
    {
        return Invoice::whereHas('lease.shop', fn ($q) => $q->where('code', $shopCode))
            ->whereColumn('amount_paid', '<', 'amount_due')->orderBy('period_start')->firstOrFail();
    }

    /** The number the next invoice or receipt of this year will get. */
    private function nextSequence(string $name): int
    {
        return (int) DB::table('sequences')->where(['name' => $name, 'year' => (int) now()->format('Y')])->value('next_value');
    }

    public function test_billing_and_receipts_pages_get_database_receipts(): void
    {
        $latest = Receipt::orderByDesc('paid_at')->orderByDesc('id')->firstOrFail();

        $this->actingAs($this->admin)->get('/receipts')->assertInertia(fn (Assert $p) => $p
            ->has('dbReceipts', Receipt::count())->where('dbReceipts.0.receiptNumber', $latest->receipt_number)
            ->has('dbInvoices', Invoice::count()));

        $this->actingAs($this->admin)->get('/invoices')->assertInertia(fn (Assert $p) => $p->has('dbReceipts', Receipt::count()));
    }

    public function test_reminders_page_gets_the_seeded_reminders(): void
    {
        $this->seed(DemoRemindersSeeder::class);
        $this->assertTrue(Reminder::count() > 0);

        $this->actingAs($this->admin)->get('/reminders')->assertInertia(fn (Assert $p) => $p
            ->component('manager/Reminders')
            ->has('dbReminders', Reminder::count())
            ->has('dbInvoices', Invoice::count())
            ->has('dbReminders.0', fn (Assert $r) => $r->hasAll(['id', 'invoiceId', 'invoiceNumber', 'tenantId', 'tenantName', 'shopCode', 'channel', 'level', 'message', 'amount', 'sentAt', 'by'])));
    }

    public function test_seeded_invoices_are_spread_over_years_and_statuses(): void
    {
        $this->assertGreaterThan(2, Invoice::pluck('period_start')->map(fn ($d) => $d->year)->unique()->count());
        foreach (['Paid', 'Partial', 'Due Soon', 'Overdue'] as $status) {
            $this->assertTrue(Invoice::where('status', $status)->exists(), "no {$status} invoice is seeded");
        }
        // Overdue invoices are late by different numbers of days, and every receipt matches its invoice's paid amount.
        $this->assertGreaterThan(3, Invoice::where('status', 'Overdue')->get()->map->daysLate()->unique()->count());
        Invoice::withSum('receipts', 'amount_paid')->get()->each(fn (Invoice $i) => $this->assertSame($i->amount_paid, (int) $i->receipts_sum_amount_paid));
    }

    public function test_recording_a_payment_updates_the_invoice_issues_a_receipt_and_is_logged(): void
    {
        $invoice = $this->unpaidInvoice('A-02');
        $paid = $invoice->amount_paid;
        $balance = $invoice->balance();
        $next = $this->nextSequence('receipt');

        $this->actingAs($this->admin)->post("/invoices/{$invoice->slug}/payments", [
            'amount' => 50000, 'paymentMethod' => 'Mobile Money', 'referenceId' => 'OM-1', 'payerPhone' => '+237600000001',
        ])->assertSessionHasNoErrors();

        $this->assertSame($paid + 50000, $invoice->fresh()->amount_paid);
        $this->assertSame('Overdue', $invoice->fresh()->status->value);

        $receipt = Receipt::where('reference_id', 'OM-1')->firstOrFail();
        $this->assertSame(sprintf('REC-%d-%04d', now()->year, $next), $receipt->receipt_number);
        $this->assertSame([$balance, $balance - 50000], [$receipt->previous_balance, $receipt->remaining_balance]);
        $this->assertSame(50000, Payment::find($receipt->payment_id)->amount);

        $this->assertSame(['payment.recorded', 'receipt.issued'], ActivityLog::orderBy('id')->pluck('action')->all());
        $this->assertSame($balance - 50000, ActivityLog::where('action', 'payment.recorded')->first()->properties['remaining_balance']);
    }

    public function test_an_administrator_managing_the_zone_gets_the_payment_once(): void
    {
        $invoice = $this->unpaidInvoice('A-02');
        $invoice->lease->shop->zone->update(['manager_id' => $this->admin->id]);

        $this->actingAs($this->admin)->post("/invoices/{$invoice->slug}/payments", ['amount' => 50000, 'paymentMethod' => 'Cash'])->assertSessionHasNoErrors();

        $receipt = Receipt::latest('id')->firstOrFail();
        $this->assertSame(1, $this->admin->notifications()->where('data', 'like', '%'.$receipt->receipt_number.'%')->count());
    }

    public function test_the_tenant_gets_an_sms_after_every_payment(): void
    {
        $sms = new class implements SmsSender
        {
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }
        };
        $this->app->instance(SmsSender::class, $sms);

        $invoice = $this->unpaidInvoice('A-02');
        $tenant = $invoice->lease->tenant;
        // No email address: this tenant is told by SMS.
        $tenant->user->update(['email' => 'a02'.User::NO_EMAIL_DOMAIN]);

        $this->actingAs($this->admin)->post("/invoices/{$invoice->slug}/payments", ['amount' => 50000, 'paymentMethod' => 'Cash'])->assertSessionHasNoErrors();

        $toTenant = array_values(array_filter($sms->sent, fn ($m) => $m[0] === $tenant->user->phone));
        $this->assertCount(1, $toTenant);
        [$phone, $message] = $toTenant[0];
        $before = count($sms->sent);
        $receipt = Receipt::latest('id')->firstOrFail();
        $this->assertSame($tenant->user->phone, $phone);
        $this->assertStringContainsString('50 000 FCFA', $message);
        $this->assertStringContainsString($receipt->receipt_number, $message);
        $this->assertStringContainsString($invoice->invoice_number, $message);
        $this->assertStringContainsString(number_format($receipt->remaining_balance, 0, ',', ' ').' FCFA', $message);
        $this->assertStringContainsString('Total still unpaid', $message);

        // The tenant and every administrator get the payment in their bell, once.
        $this->assertTrue($tenant->user->notifications()->where('data', 'like', '%"kind":"payment"%')->where('data', 'like', '%'.$receipt->receipt_number.'%')->exists());
        $this->assertTrue($this->admin->notifications()->where('data', 'like', '%"kind":"payment"%')->where('data', 'like', '%'.$receipt->receipt_number.'%')->exists());

        // So does the manager of the shop's zone, and no other zone manager.
        $zoneManagers = User::whereHas('role', fn ($q) => $q->where('name', 'Property Manager'))->get();
        $own = $invoice->lease->shop->zone->manager_id;
        $this->assertContains($own, $zoneManagers->pluck('id'));
        $this->assertGreaterThan(1, $zoneManagers->count());
        foreach ($zoneManagers as $manager) {
            $this->assertSame($manager->id === $own, $manager->notifications()->where('data', 'like', '%'.$receipt->receipt_number.'%')->exists());
        }

        // A refused payment sends nothing.
        $this->actingAs($this->admin)->post("/invoices/{$invoice->slug}/payments", ['amount' => 0, 'paymentMethod' => 'Cash'])->assertSessionHasErrors('amount');
        $this->assertCount($before, $sms->sent);
    }

    public function test_an_overpayment_is_capped_and_a_paid_invoice_refuses_more(): void
    {
        $invoice = $this->unpaidInvoice('A-02');

        $this->actingAs($this->admin)->post("/invoices/{$invoice->slug}/payments", ['amount' => 9000000, 'paymentMethod' => 'Cash'])->assertSessionHasNoErrors();

        $invoice = $invoice->fresh();
        $this->assertSame($invoice->amount_due, $invoice->amount_paid);
        $this->assertSame('Paid', $invoice->status->value);

        $this->actingAs($this->admin)->post("/invoices/{$invoice->slug}/payments", ['amount' => 1, 'paymentMethod' => 'Cash'])->assertSessionHasErrors('amount');
        $this->assertSame(1, ActivityLog::where('action', 'payment.recorded')->count());
    }

    public function test_the_same_payment_cannot_be_recorded_twice(): void
    {
        $invoice = $this->unpaidInvoice('A-02');
        $url = "/invoices/{$invoice->slug}/payments";

        // A double click: the same amount on the same invoice moments later is refused.
        $this->actingAs($this->admin)->post($url, ['amount' => 1000, 'paymentMethod' => 'Cash'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post($url, ['amount' => 1000, 'paymentMethod' => 'Cash'])->assertSessionHasErrors('amount');
        $this->assertSame(1000, $invoice->fresh()->amount_paid - $invoice->amount_paid);

        // A Mobile Money reference pays once: not again on this invoice, nor for another tenant.
        $this->travel(5)->minutes();
        $momo = ['amount' => 500, 'paymentMethod' => 'Mobile Money', 'referenceId' => 'MP261230.1234.A5', 'payerPhone' => '+237670000000'];
        $this->actingAs($this->admin)->post($url, $momo)->assertSessionHasNoErrors();
        $this->travel(5)->minutes();
        $this->actingAs($this->admin)->post($url, [...$momo, 'amount' => 700])->assertSessionHasErrors('referenceId');
        $other = $this->unpaidInvoice('B-02');
        $this->assertNotSame($invoice->lease->tenant_id, $other->lease->tenant_id);
        $this->actingAs($this->admin)->post("/invoices/{$other->slug}/payments", $momo)->assertSessionHasErrors('referenceId');

        $this->assertSame(2, ActivityLog::where('action', 'payment.recorded')->count());
    }

    public function test_payment_rules_and_zone_access(): void
    {
        $this->actingAs($this->admin)->post("/invoices/{$this->unpaidInvoice('A-02')->slug}/payments", ['amount' => 0, 'paymentMethod' => 'Gold'])
            ->assertSessionHasErrors(['amount', 'paymentMethod']);

        // B-02 is in Akwa; Chantal only works in Central Market Plaza.
        $chantal = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();
        $this->actingAs($chantal)->post("/invoices/{$this->unpaidInvoice('B-02')->slug}/payments", ['amount' => 1000, 'paymentMethod' => 'Cash'])->assertForbidden();
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_an_invoice_can_be_issued_and_is_logged(): void
    {
        $next = $this->nextSequence('invoice');
        $this->actingAs($this->admin)->post('/invoices', [
            'leaseId' => 'lease-a01', 'periodLabel' => 'January 2027 Rent', 'dueDate' => '2027-01-10',
            'items' => [['description' => '<b>Base rent</b>', 'amount' => 450000], ['description' => 'Service charge', 'amount' => 20000]],
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::where('period_label', 'January 2027 Rent')->firstOrFail();
        $this->assertSame(sprintf('INV-%d-%d', now()->year, $next), $invoice->invoice_number);
        $this->assertSame(470000, $invoice->amount_due);
        $this->assertSame('Base rent', $invoice->items()->first()->description);
        $this->assertSame('invoice.created', ActivityLog::latest('id')->first()->action);

        // the same subscription cannot be billed twice for a month
        $this->actingAs($this->admin)->post('/invoices', [
            'leaseId' => 'lease-a01', 'periodLabel' => 'again', 'dueDate' => '2027-01-20', 'items' => [['description' => 'x', 'amount' => 1]],
        ])->assertSessionHasErrors('dueDate');
    }
}
