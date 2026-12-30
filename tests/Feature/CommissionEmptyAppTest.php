<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A new app, with no tenants, subscriptions or payments yet, has no commission at all. */
class CommissionEmptyAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empty_app_has_no_commission_month(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Setting::put('app', ['commission' => 10]);
        $admin = User::factory()->create(['role_id' => Role::where('name', 'Administrator')->value('id'), 'active' => true]);

        foreach (['/commissions', '/reports/commission'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn ($p) => $p->where('months', []));
        }
    }
}
