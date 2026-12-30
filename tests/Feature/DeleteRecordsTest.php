<?php

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Enums\ShopStatus;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Role;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteRecordsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoUsersSeeder::class);
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
    }

    private function shop(string $code): Shop
    {
        $zone = Zone::firstOrCreate(['slug' => 'z'], ['name' => 'Zone', 'town' => 'Douala', 'lat' => 4, 'lng' => 9]);

        return Shop::create(['zone_id' => $zone->id, 'code' => $code, 'area_sqm' => 40, 'monthly_rent' => 100000, 'status' => ShopStatus::Available, 'amenities' => []]);
    }

    private function tenant(string $phone = '+237600000777'): Tenant
    {
        $user = User::factory()->create(['phone' => $phone, 'role_id' => Role::firstOrCreate(['name' => 'Tenant'])->id]);

        return Tenant::create(['user_id' => $user->id, 'slug' => 'tn-'.$user->id, 'business_name' => 'Shop Co', 'contact_name' => 'Owner', 'joined_date' => '2026-10-01', 'language' => 'en']);
    }

    private function lease(Shop $shop, Tenant $tenant): Lease
    {
        $lease = Lease::create([
            'shop_id' => $shop->id, 'tenant_id' => $tenant->id, 'monthly_rent' => 100000, 'billing_cycle' => BillingCycle::Monthly,
            'start_date' => '2026-10-05', 'end_date' => '2030-12-31', 'security_deposit' => 0, 'status' => LeaseStatus::Active,
        ]);
        $shop->update(['status' => ShopStatus::DueSoon]);
        Invoice::create([
            'slug' => 'inv-2026-'.$lease->id, 'invoice_number' => 'INV-2026-'.$lease->id, 'lease_id' => $lease->id,
            'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'period_label' => 'October 2026', 'due_date' => '2026-10-10',
            'amount_due' => 100000, 'amount_paid' => 0, 'status' => InvoiceStatus::DueSoon,
        ]);

        return $lease;
    }

    public function test_only_administrators_can_delete(): void
    {
        $shop = $this->shop('A-01');
        $manager = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Zone Manager'])->id]);

        $this->actingAs($manager)->post('/records/delete', ['type' => 'shop', 'ids' => ['shop-a01']])->assertForbidden();
        $this->assertModelExists($shop);
    }

    public function test_shops_are_deleted_in_bulk_but_a_rented_one_is_kept(): void
    {
        $free = $this->shop('A-01');
        $rented = $this->shop('A-02');
        $this->lease($rented, $this->tenant());

        $this->actingAs($this->admin)->post('/records/delete', ['type' => 'shop', 'ids' => ['shop-a01', 'shop-a02']])->assertRedirect();

        $this->assertModelMissing($free);
        $this->assertModelExists($rented);
    }

    public function test_an_unpaid_subscription_is_deleted_with_its_invoices_and_frees_the_shop(): void
    {
        $shop = $this->shop('B-01');
        $lease = $this->lease($shop, $this->tenant());

        $this->actingAs($this->admin)->post('/records/delete', ['type' => 'lease', 'ids' => ['lease-b01']])->assertRedirect();

        $this->assertModelMissing($lease);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(ShopStatus::Available, $shop->fresh()->status);
    }

    public function test_paid_invoices_and_their_subscription_are_kept(): void
    {
        $lease = $this->lease($this->shop('C-01'), $this->tenant());
        $invoice = $lease->invoices()->first();
        $invoice->update(['amount_paid' => 5000]);

        $this->actingAs($this->admin)->post('/records/delete', ['type' => 'invoice', 'ids' => [$invoice->slug]]);
        $this->actingAs($this->admin)->post('/records/delete', ['type' => 'lease', 'ids' => ['lease-c01']]);

        $this->assertModelExists($invoice);
        $this->assertModelExists($lease);
    }

    public function test_a_tenant_without_subscriptions_is_deleted_with_its_account(): void
    {
        $tenant = $this->tenant();
        $busy = $this->tenant('+237600000888');
        $this->lease($this->shop('D-01'), $busy)->invoices()->first()->update(['amount_paid' => 5000]);

        $this->actingAs($this->admin)->post('/records/delete', ['type' => 'tenant', 'ids' => [$tenant->slug, $busy->slug]]);

        $this->assertModelMissing($tenant);
        $this->assertNull(User::find($tenant->user_id));
        $this->assertModelExists($busy);
    }

    public function test_a_tenant_entered_by_mistake_goes_with_their_unpaid_subscription(): void
    {
        $tenant = $this->tenant();
        $shop = $this->shop('D-02');
        $lease = $this->lease($shop, $tenant);

        $this->actingAs($this->admin)->post('/records/delete', ['type' => 'tenant', 'ids' => [$tenant->slug]])->assertSessionHasNoErrors();

        $this->assertModelMissing($tenant);
        $this->assertModelMissing($lease);
        $this->assertSame(0, Invoice::where('lease_id', $lease->id)->count());
        $this->assertSame('available', $shop->fresh()->status->value);
    }

    public function test_an_administrator_cannot_delete_their_own_account(): void
    {
        $this->actingAs($this->admin)->post('/records/delete', ['type' => 'user', 'ids' => [(string) $this->admin->id]]);

        $this->assertModelExists($this->admin);
    }

    public function test_a_tenant_cannot_delete_anything(): void
    {
        $tenant = $this->tenant();
        $shop = $this->shop('E-01');

        $this->actingAs($tenant->user)->post('/records/delete', ['type' => 'shop', 'ids' => ['shop-e01']])->assertForbidden();
        $this->assertModelExists($shop);
    }
}
