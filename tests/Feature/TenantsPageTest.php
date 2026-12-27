<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoLeasesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_sees_every_tenant_from_the_database(): void
    {
        $this->seed(DemoLeasesSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();

        $this->actingAs($admin)->get('/tenants')->assertInertia(fn (Assert $p) => $p
            ->component('manager/Tenants')
            ->has('dbTenants', 14)
            ->where('dbTenants.0.id', 'ten-maison-elegance')
            ->where('dbTenants.0.email', 'clarisse@maisonelegance.cm')
            ->where('dbTenants.0.businessName', 'Maison Élégance'));

        $this->actingAs($admin)->get('/tenants/ten-techhub')->assertInertia(fn (Assert $p) => $p->where('tenantId', 'ten-techhub'));
    }

    public function test_a_zone_manager_only_sees_tenants_with_a_lease_in_their_zones(): void
    {
        $this->seed(DemoLeasesSeeder::class);
        $manager = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();

        $this->actingAs($manager)->get('/tenants')->assertInertia(fn (Assert $p) => $p
            ->has('dbTenants', 9)
            ->where('dbShops.0.tenantId', 'ten-atelier-lumiere')
            ->where('dbShops.0.leaseId', 'lease-a01')
            ->where('dbLeases.0.complexId', 'central-plaza'));
    }
}
