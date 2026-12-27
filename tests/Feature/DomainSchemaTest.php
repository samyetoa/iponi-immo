<?php

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShopStatus;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;
use App\Support\Sequence;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Tests\TestCase;

class DomainSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function zone(?User $manager = null): Zone
    {
        return Zone::create([
            'slug' => 'akwa-gallery', 'name' => 'Akwa Commercial Gallery', 'town' => 'Douala',
            'lat' => 4.0511, 'lng' => 9.7003, 'manager_id' => $manager?->id,
        ]);
    }

    private function shop(Zone $zone, string $code = 'B-104'): Shop
    {
        return Shop::create([
            'zone_id' => $zone->id, 'code' => $code, 'area_sqm' => 52, 'monthly_rent' => 480000,
            'status' => ShopStatus::Available, 'amenities' => ['Central AC'],
        ]);
    }

    private function tenant(): Tenant
    {
        $role = Role::firstOrCreate(['name' => 'Tenant']);
        $user = User::factory()->create(['role_id' => $role->id]);

        return Tenant::create([
            'user_id' => $user->id, 'business_name' => 'Maison Élégance', 'contact_name' => 'Clarisse Ndiaye',
            'joined_date' => '2025-01-15',
        ]);
    }

    private function lease(Shop $shop, Tenant $tenant): Lease
    {
        return Lease::create([
            'shop_id' => $shop->id, 'tenant_id' => $tenant->id, 'monthly_rent' => 480000,
            'billing_cycle' => BillingCycle::Quarterly, 'start_date' => '2026-01-01', 'end_date' => '2027-12-31',
            'security_deposit' => 960000, 'status' => LeaseStatus::Active,
        ]);
    }

    private function invoice(Lease $lease, string $number = 'INV-2026-1208', string $start = '2026-12-01'): Invoice
    {
        $invoice = Invoice::create([
            'invoice_number' => $number, 'lease_id' => $lease->id, 'period_start' => $start, 'period_end' => '2026-12-31',
            'period_label' => 'December 2026 Rent', 'due_date' => '2026-12-05', 'amount_due' => 480000,
            'status' => InvoiceStatus::DueSoon,
        ]);
        $invoice->items()->createMany([
            ['description' => 'Monthly Base Rent', 'amount' => 450000],
            ['description' => 'HVAC & Security', 'amount' => 30000],
        ]);

        return $invoice;
    }

    public function test_role_permissions_and_user_role(): void
    {
        $perm = Permission::create(['name' => 'Record payments']);
        $role = Role::create(['name' => 'Accountant']);
        $role->permissions()->attach($perm);
        $user = User::factory()->create(['role_id' => $role->id]);

        $this->assertTrue($user->role->is($role));
        $this->assertTrue($user->hasPermission('Record payments'));
        $this->assertFalse($user->hasPermission('Manage users'));
        $this->assertFalse($user->isAdministrator());

        $admin = User::factory()->create(['role_id' => Role::create(['name' => 'Administrator'])->id]);
        $this->assertTrue($admin->hasPermission('Manage users'));
    }

    public function test_zone_access_comes_from_zone_user_not_the_role(): void
    {
        $manager = User::factory()->create();
        $other = User::factory()->create();
        $zone = $this->zone($manager);
        $zone->users()->attach($manager);

        $this->assertTrue($manager->canAccessZone($zone->id));
        $this->assertFalse($other->canAccessZone($zone->id));
        $this->assertTrue($zone->manager->is($manager));
        $this->assertCount(1, $manager->managedZones);
    }

    public function test_a_tenant_is_linked_to_its_user_account_once(): void
    {
        $tenant = $this->tenant();

        $this->assertTrue($tenant->user->tenant->is($tenant));
        $this->assertTrue($tenant->user->isTenant());

        $this->expectException(QueryException::class);
        Tenant::create(['user_id' => $tenant->user_id, 'business_name' => 'Dup', 'contact_name' => 'Dup', 'joined_date' => '2026-01-01']);
    }

    public function test_current_lease_is_derived_and_a_shop_can_be_relet(): void
    {
        $shop = $this->shop($this->zone());
        $first = $this->lease($shop, $this->tenant());
        $this->assertTrue($shop->currentLease->is($first));

        $first->update(['status' => LeaseStatus::Ended, 'ended_at' => '2026-06-30']);
        $this->assertNull($shop->fresh()->currentLease);

        $second = $this->lease($shop, $first->tenant);
        $this->assertTrue($shop->fresh()->currentLease->is($second));
        $this->assertCount(2, $shop->leases);
        $this->assertSame(ShopStatus::Available, $shop->status);
    }

    public function test_lease_cycle_amount_and_invoice_balance(): void
    {
        $lease = $this->lease($this->shop($this->zone()), $this->tenant());
        $this->assertSame(1440000, $lease->cycleAmount());

        $invoice = $this->invoice($lease);
        $this->assertSame(480000, $invoice->balance());
        $this->assertSame(480000, $invoice->items()->sum('amount'));
        $this->assertGreaterThan(0, $invoice->daysLate());

        $invoice->update(['amount_paid' => 480000]);
        $this->assertSame(0, $invoice->balance());
        $this->assertSame(0, $invoice->daysLate());
    }

    public function test_a_lease_cannot_be_billed_twice_for_the_same_period(): void
    {
        $lease = $this->lease($this->shop($this->zone()), $this->tenant());
        $this->invoice($lease, 'INV-2026-1', '2026-12-01');

        $this->expectException(QueryException::class);
        $this->invoice($lease, 'INV-2026-2', '2026-12-01');
    }

    public function test_a_payment_is_split_into_receipts(): void
    {
        $tenant = $this->tenant();
        $lease = $this->lease($this->shop($this->zone()), $tenant);
        $invoice = $this->invoice($lease);

        $payment = Payment::create([
            'tenant_id' => $tenant->id, 'amount' => 200000, 'payment_method' => PaymentMethod::MobileMoney,
            'reference_id' => 'OM-1', 'payer_phone' => '+237699000000', 'paid_at' => '2026-12-06 14:42',
        ]);
        $receipt = Receipt::create([
            'receipt_number' => Sequence::receiptNumber(2026), 'payment_id' => $payment->id, 'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number, 'shop_code' => 'B-104', 'zone_name' => 'Akwa Commercial Gallery',
            'tenant_business_name' => $tenant->business_name, 'tenant_contact_name' => $tenant->contact_name,
            'period_label' => $invoice->period_label, 'amount_paid' => 200000, 'previous_balance' => 480000,
            'remaining_balance' => 280000, 'payment_method' => PaymentMethod::MobileMoney, 'reference_id' => 'OM-1',
            'paid_at' => '2026-12-06 14:42',
        ]);

        $this->assertSame('REC-2026-0001', $receipt->receipt_number);
        $this->assertTrue($payment->receipts->first()->is($receipt));
        $this->assertTrue($receipt->invoice->is($invoice));
        $this->assertSame(PaymentMethod::MobileMoney, $receipt->fresh()->payment_method);
        $this->assertSame(1, $tenant->payments()->count());
        $this->assertSame(1, $tenant->invoices()->count());
    }

    public function test_sequences_increment_per_name_and_year(): void
    {
        $this->assertSame('INV-2026-1', Sequence::invoiceNumber(2026));
        $this->assertSame('INV-2026-2', Sequence::invoiceNumber(2026));
        $this->assertSame('INV-2027-1', Sequence::invoiceNumber(2027));
        $this->assertSame('REC-2026-0001', Sequence::receiptNumber(2026));
    }

    public function test_settings_store_json_values(): void
    {
        Setting::put('billing', ['auto' => true, 'due_in_days' => 10]);
        Setting::put('billing', ['auto' => false, 'due_in_days' => 15]);

        $this->assertSame(['auto' => false, 'due_in_days' => 15], Setting::get('billing'));
        $this->assertSame('x', Setting::get('missing', 'x'));
    }

    public function test_invoice_items_cascade_when_the_invoice_is_deleted(): void
    {
        $invoice = $this->invoice($this->lease($this->shop($this->zone()), $this->tenant()));
        $this->assertSame(2, InvoiceItem::count());

        $invoice->delete();
        $this->assertSame(0, InvoiceItem::count());
    }

    public function test_notifications_can_be_stored_for_a_user(): void
    {
        $user = User::factory()->create();
        $user->notify(new class extends Notification
        {
            /** @return array<int, string> */
            public function via(object $notifiable): array
            {
                return ['database'];
            }

            /** @return array<string, string> */
            public function toArray(object $notifiable): array
            {
                return ['title' => 'Payment received', 'screen' => 'receipt', 'id' => '1'];
            }
        });

        $this->assertSame(1, $user->unreadNotifications()->count());
        $user->unreadNotifications->markAsRead();
        $this->assertSame(0, $user->unreadNotifications()->count());
    }
}
