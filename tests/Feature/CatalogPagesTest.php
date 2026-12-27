<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;
use Database\Seeders\DemoShopsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_sees_every_zone_and_shop(): void
    {
        $this->seed(DemoShopsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();

        $this->actingAs($admin)->get('/shops')->assertInertia(fn (Assert $p) => $p
            ->component('manager/Shops')->has('dbZones', 2)->has('dbShops', 28)
            ->where('dbShops.0.id', 'shop-a01')->where('dbShops.0.complexId', 'central-plaza'));

        $this->actingAs($admin)->get('/zones')->assertInertia(fn (Assert $p) => $p->has('dbZones', 2)->has('dbShops', 28));
    }

    public function test_a_zone_manager_only_sees_their_own_zone(): void
    {
        $this->seed(DemoShopsSeeder::class);
        $manager = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();

        $this->actingAs($manager)->get('/shops')->assertInertia(fn (Assert $p) => $p
            ->has('dbZones', 1)->where('dbZones.0.id', 'central-plaza')->has('dbShops', 13));
    }

    public function test_an_administrator_can_add_and_edit_a_shop(): void
    {
        $this->seed(DemoShopsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $new = ['code' => 'z-01', 'complexId' => 'akwa-gallery', 'block' => 'Block Z', 'floor' => 'Ground Floor', 'areaSqm' => 30, 'monthlyRent' => 200000, 'minMonths' => 3];

        $this->actingAs($admin)->post('/shops', $new)->assertSessionHasNoErrors();
        $shop = Shop::where('code', 'Z-01')->firstOrFail();
        $this->assertSame('available', $shop->status->value);

        $this->actingAs($admin)->patch('/shops/Z-01', [...$new, 'monthlyRent' => 250000])->assertSessionHasNoErrors();
        $this->assertSame(250000, $shop->fresh()->monthly_rent);

        $this->actingAs($admin)->post('/shops', $new)->assertSessionHasErrors('code');
    }

    public function test_a_zone_manager_cannot_add_shops_nor_move_one_to_another_zone(): void
    {
        $this->seed(DemoShopsSeeder::class);
        $manager = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();

        $this->actingAs($manager)->post('/shops', ['code' => 'Q-01', 'complexId' => 'central-plaza', 'areaSqm' => 20, 'monthlyRent' => 1000])->assertForbidden();
        $this->assertFalse(Shop::where('code', 'Q-01')->exists());

        $this->actingAs($manager)->patch('/shops/A-01', ['code' => 'A-01', 'complexId' => 'akwa-gallery', 'areaSqm' => 20, 'monthlyRent' => 1000])->assertSessionHasErrors('complexId');
    }

    public function test_only_an_administrator_can_add_or_edit_zones(): void
    {
        $this->seed(DemoShopsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $chantal = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();
        $data = ['name' => 'Bonapriso Hub', 'town' => 'Douala', 'lat' => 4.03, 'lng' => 9.69, 'managerId' => $chantal->id];

        $this->actingAs($chantal)->post('/zones', $data)->assertForbidden();
        $this->actingAs($admin)->post('/zones', $data)->assertSessionHasNoErrors();

        $zone = Zone::where('slug', 'bonapriso-hub')->firstOrFail();
        $this->assertTrue($chantal->canAccessZone($zone->id));
        $this->assertSame(1, $zone->collectorStints()->whereNull('to_date')->count());

        $this->actingAs($admin)->patch('/zones/bonapriso-hub', [...$data, 'name' => 'Bonapriso Hub 2'])->assertSessionHasNoErrors();
        $this->assertSame('Bonapriso Hub 2', $zone->fresh()->name);
    }

    public function test_text_fields_are_stripped_of_html(): void
    {
        $this->seed(DemoShopsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();

        // Another administrator can run a zone.
        $other = User::factory()->create(['role_id' => \App\Models\Role::where('name', 'Administrator')->value('id'), 'active' => true]);
        $this->actingAs($admin)->post('/zones', ['name' => 'Admin Run Zone', 'managerId' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame($other->id, Zone::where('name', 'Admin Run Zone')->value('manager_id'));

        $this->actingAs($admin)->post('/zones', ['name' => ' <b>Safe</b> Zone<script>x</script> ', 'town' => '<i>Douala</i>'])->assertSessionHasNoErrors();
        $zone = Zone::where('slug', 'like', 'safe-zone%')->firstOrFail();
        $this->assertSame('Safe Zonex', $zone->name);
        $this->assertSame('Douala', $zone->town);

        $this->actingAs($admin)->post('/shops', ['code' => 'h-1', 'complexId' => 'akwa-gallery', 'block' => '<u>Block H</u>', 'areaSqm' => 10, 'monthlyRent' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Block H', Shop::where('code', 'H-1')->value('block'));
    }

    public function test_field_rules_reject_bad_input(): void
    {
        $this->seed(DemoShopsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $tenant = User::where('email', 'clarisse@maisonelegance.cm')->firstOrFail();

        $this->actingAs($admin)->post('/shops', ['code' => 'bad code!', 'complexId' => 'nope', 'areaSqm' => 0, 'monthlyRent' => -5])
            ->assertSessionHasErrors(['code', 'complexId', 'areaSqm', 'monthlyRent']);

        $this->actingAs($admin)->post('/zones', ['name' => 'Central Market Plaza'])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post('/zones', ['name' => 'Half Zone', 'lat' => 4.0])->assertSessionHasErrors('lng');
        $this->actingAs($admin)->post('/zones', ['name' => 'Tenant Zone', 'managerId' => $tenant->id])->assertSessionHasErrors('managerId');
    }

    public function test_shops_carry_their_real_lease_history(): void
    {
        $this->seed(DemoShopsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $tenant = Tenant::firstOrFail();
        $shop = Shop::where('code', 'A-01')->firstOrFail();

        Lease::create(['shop_id' => $shop->id, 'tenant_id' => $tenant->id, 'monthly_rent' => 450000, 'start_date' => '2025-01-01', 'end_date' => '2025-12-31', 'status' => 'Ended', 'ended_at' => '2025-11-30']);
        Lease::create(['shop_id' => $shop->id, 'tenant_id' => $tenant->id, 'monthly_rent' => 480000, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'Active']);

        $this->actingAs($admin)->get('/shops/shop-a01')->assertInertia(fn (Assert $p) => $p
            ->where('dbShops.0.code', 'A-01')
            ->has('dbShops.0.leases', 2)
            ->where('dbShops.0.leases.0.current', true)
            ->where('dbShops.0.leases.1.to', '2025-11-30')
            ->where('dbShops.1.leases', []));
    }
}
