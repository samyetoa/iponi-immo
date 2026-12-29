<?php

namespace Tests\Feature;

use App\Enums\ReminderChannel;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\User;
use App\Services\BillingNotifier;
use App\Services\InvoiceGenerator;
use App\Services\Sms\SmsSender;
use Database\Seeders\DemoLeasesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Who gets what in the bell: a tenant only about their own shops, a zone manager only about invoices,
 * payments and reminders in the zones they manage, an administrator about everything.
 */
class NotificationAudienceTest extends TestCase
{
    use RefreshDatabase;

    private Invoice $invoice;

    private User $admin;

    private User $ownManager;

    /** @var Collection<int, User> */
    private Collection $otherManagers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 12:00:00');
        // Texts go nowhere: only the bell is under test.
        $this->app->instance(SmsSender::class, new class implements SmsSender
        {
            public function send(string $phone, string $message): void {}
        });
        $this->seed(DemoLeasesSeeder::class);

        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        // An unpaid invoice of a shop whose zone has a manager.
        $this->invoice = Invoice::with('lease.shop.zone', 'lease.tenant.user')->whereColumn('amount_paid', '<', 'amount_due')->get()
            ->first(fn (Invoice $i) => $i->lease->shop->zone->manager_id !== null)
            ?? app(InvoiceGenerator::class)->generateFor(Lease::active()->get()->first(fn (Lease $l) => $l->shop->zone->manager_id !== null), now())[0];
        $this->assertGreaterThan(0, $this->invoice->balance());
        $lease = $this->invoice->lease;

        $managers = User::whereHas('role', fn ($q) => $q->where('name', 'Property Manager'))->get();
        $this->ownManager = $managers->firstWhere('id', $lease->shop->zone->manager_id);
        $this->otherManagers = $managers->reject(fn (User $u) => $u->is($this->ownManager))->values();
        $this->assertNotEmpty($this->otherManagers, 'the demo data needs a second zone manager');
    }

    private function has(User $user, string $kind): bool
    {
        return $user->notifications()->where('data', 'like', '%"kind":"'.$kind.'"%')->exists();
    }

    /** Tenants other than the invoice's own. */
    private function otherTenants(): Collection
    {
        return User::whereHas('tenant', fn ($q) => $q->whereKeyNot($this->invoice->lease->tenant_id))->get();
    }

    public function test_an_invoice_reaches_its_tenant_administrators_and_the_zone_manager_only(): void
    {
        app(BillingNotifier::class)->notifyInvoice($this->invoice);

        $this->assertTrue($this->has($this->invoice->lease->tenant->user, 'invoice'));
        $this->assertTrue($this->has($this->admin, 'invoice'));
        $this->assertTrue($this->has($this->ownManager, 'invoice'));
        $this->otherManagers->each(fn (User $u) => $this->assertFalse($this->has($u, 'invoice'), "{$u->name} manages another zone"));
        $this->otherTenants()->each(fn (User $u) => $this->assertFalse($this->has($u, 'invoice'), "{$u->name} is another tenant"));

        // Sent again (the nightly run retries invoices whose SMS failed): still one notification each.
        app(BillingNotifier::class)->notifyInvoice($this->invoice->fresh());
        $this->assertSame(1, $this->admin->notifications()->where('data', 'like', '%"kind":"invoice"%')->count());
    }

    public function test_a_reminder_reaches_its_tenant_administrators_and_the_zone_manager_only(): void
    {
        $this->assertNotSame([], app(BillingNotifier::class)->remindInvoice($this->invoice, null, [ReminderChannel::Sms->value], null, $this->admin));

        $this->assertTrue($this->has($this->invoice->lease->tenant->user, 'reminder'));
        $this->assertTrue($this->has($this->admin, 'reminder'));
        $this->assertTrue($this->has($this->ownManager, 'reminder'));
        $this->otherManagers->each(fn (User $u) => $this->assertFalse($this->has($u, 'reminder')));
        $this->otherTenants()->each(fn (User $u) => $this->assertFalse($this->has($u, 'reminder')));
    }

    public function test_a_new_subscription_reaches_administrators_but_not_zone_managers(): void
    {
        app(BillingNotifier::class)->notifyLease($this->invoice);

        $this->assertTrue($this->has($this->admin, 'lease'));
        $this->assertFalse($this->has($this->ownManager, 'lease'));
        $this->otherManagers->each(fn (User $u) => $this->assertFalse($this->has($u, 'lease')));
        $this->otherTenants()->each(fn (User $u) => $this->assertFalse($this->has($u, 'lease')));
    }
}
