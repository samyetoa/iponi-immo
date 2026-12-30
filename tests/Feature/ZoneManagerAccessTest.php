<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;
use Database\Seeders\DemoPaymentsSeeder;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SeedsDatabaseOncePerClass;
use Tests\TestCase;

/** A zone manager (Property Manager role) works only in the zones they manage, and only on the screens they need. */
class ZoneManagerAccessTest extends TestCase
{
    use SeedsDatabaseOncePerClass;

    protected string $seeder = DemoPaymentsSeeder::class;

    private const ALLOWED = [
        'dashboard', 'agenda', 'shops.index', 'shops.show', 'shops.update', 'shops.occupancy.pdf',
        'tenants.index', 'tenants.show', 'tenants.update', 'leases.index', 'leases.store', 'leases.end',
        'invoices.index', 'invoices.store', 'invoices.pay', 'invoices.payments.store', 'receipts.index', 'receipts.show',
        'reminders.index', 'configuration.profile', 'configuration.profile.update', 'configuration.profile.password',
    ];

    private User $chantal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chantal = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();
    }

    private function key(string $prefix, Shop $shop): string
    {
        return $prefix.strtolower(str_replace('-', '', $shop->code));
    }

    private function rentPayload(array $over = []): array
    {
        return [
            'shopId' => 'shop-a05', 'monthlyRent' => 300000, 'billingCycle' => 'Monthly', 'startDate' => '2026-12-15',
            'securityDeposit' => 600000, 'activity' => 'Clothing', 'monthsUpfront' => 3, ...$over,
        ];
    }

    public function test_every_other_manager_route_is_forbidden(): void
    {
        $this->withoutMiddleware(SubstituteBindings::class);
        $this->actingAs($this->chantal);
        $refused = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('portal:manager', $route->gatherMiddleware(), true) || in_array($route->getName(), self::ALLOWED, true)) {
                continue;
            }
            $uri = preg_replace('/\{[^}]+\}/', '1', str_replace('{month}', '2026-01', $route->uri()));
            $this->call($route->methods()[0], '/'.$uri)->assertForbidden();
            $refused++;
        }

        $this->assertGreaterThan(30, $refused);
    }

    public function test_the_allowed_screens_only_carry_their_zone(): void
    {
        foreach (['/dashboard', '/agenda', '/shops', '/tenants', '/subscriptions', '/invoices', '/receipts', '/reminders'] as $url) {
            $this->actingAs($this->chantal)->get($url)->assertOk()->assertInertia(function (Assert $p) use ($url) {
                $props = $p->toArray()['props'];
                $this->assertSame(['central-plaza'], array_column($props['dbZones'], 'id'), $url);
                foreach (['dbShops', 'dbLeases', 'dbInvoices'] as $list) {
                    $this->assertNotEmpty($props[$list], "$url $list");
                    $this->assertSame(['central-plaza'], array_values(array_unique(array_column($props[$list], 'complexId'))), "$url $list");
                }
                $this->assertEmpty($props['dbIssues'] ?? [], $url);
            });
        }

        $this->actingAs($this->chantal)->get('/configuration/profile')->assertOk();
    }

    public function test_they_do_not_receive_the_contact_details_of_other_staff(): void
    {
        $this->actingAs($this->chantal)->get('/dashboard')->assertInertia(function (Assert $p) {
            foreach ($p->toArray()['props']['dbCollectors'] as $c) {
                if ($c['id'] !== (string) $this->chantal->id) {
                    $this->assertSame(['', ''], [$c['email'], $c['phone']]);
                }
            }
        });
    }

    public function test_they_lose_a_zone_as_soon_as_someone_else_manages_it(): void
    {
        $zone = Zone::where('slug', 'central-plaza')->firstOrFail();
        $this->assertTrue($this->chantal->canAccessZone($zone->id));

        $zone->update(['manager_id' => User::where('email', 'paul@boutikflow.cm')->value('id')]);

        $this->assertFalse($this->chantal->canAccessZone($zone->id));
        $this->actingAs($this->chantal)->get('/shops')->assertInertia(fn (Assert $p) => $p->has('dbZones', 0)->has('dbShops', 0));
    }

    public function test_they_can_run_their_own_zone(): void
    {
        $this->actingAs($this->chantal)->patch('/shops/A-05', ['code' => 'A-05', 'complexId' => 'central-plaza', 'areaSqm' => 33, 'monthlyRent' => 300000])->assertSessionHasNoErrors();
        $this->assertSame(33, Shop::where('code', 'A-05')->value('area_sqm'));

        $mine = Lease::active()->whereHas('shop.zone', fn ($q) => $q->where('slug', 'central-plaza'))->firstOrFail()->tenant;
        $this->post('/subscriptions', $this->rentPayload(['tenantId' => $mine->slug]))->assertSessionHasNoErrors();
        $this->assertTrue(Lease::active()->whereHas('shop', fn ($q) => $q->where('code', 'A-05'))->exists());

        $invoice = Invoice::whereHas('lease.shop', fn ($q) => $q->where('code', 'A-05'))->firstOrFail();
        $this->post("/invoices/{$invoice->slug}/payments", ['amount' => 1000, 'paymentMethod' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertSame(1000, $invoice->fresh()->amount_paid);
    }

    public function test_they_cannot_touch_another_zone(): void
    {
        $lease = Lease::active()->whereHas('shop.zone', fn ($q) => $q->where('slug', 'akwa-gallery'))
            ->whereDoesntHave('tenant.leases.shop.zone', fn ($q) => $q->where('slug', 'central-plaza'))->with('shop', 'tenant')->firstOrFail();

        $this->actingAs($this->chantal);
        $this->patch("/shops/{$lease->shop->code}", ['code' => $lease->shop->code, 'complexId' => 'central-plaza', 'areaSqm' => 1, 'monthlyRent' => 1])->assertForbidden();
        $this->post("/shops/{$lease->shop->code}/end-lease", ['condition' => 'good'])->assertForbidden();
        $this->patch("/tenants/{$lease->tenant->slug}", ['businessName' => 'x'])->assertForbidden();
        $this->post('/invoices', ['leaseId' => $this->key('lease-', $lease->shop), 'periodLabel' => 'x', 'dueDate' => '2030-01-01', 'items' => [['description' => 'x', 'amount' => 1]]])->assertSessionHasErrors('leaseId');
        // Renting one of their shops to a tenant of another zone would expose that tenant's account.
        $this->post('/subscriptions', $this->rentPayload(['tenantId' => $lease->tenant->slug]))->assertSessionHasErrors('tenantId');
        $this->assertSame(1, Tenant::whereKey($lease->tenant_id)->count());
    }
}
