<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UsersPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_gets_the_real_users_roles_and_permissions(): void
    {
        $this->seed(DemoUsersSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();

        $this->actingAs($admin)->get('/configuration/users')->assertInertia(
            fn (Assert $page) => $page
                ->component('manager/Users')
                ->where('canManageUsers', true)
                ->has('users', 3)
                ->where('users.0.name', 'Marc-Antoine Ekoto')
                ->where('users.0.role', 'Administrator')
                ->where('users.0.email', 'admin@boutikflow.cm')
                ->where('users.0.active', true)
                // Tenants are customers, not staff: kept out of the Users list, in their own tenantUsers list.
                ->has('tenantUsers', 2)
                ->where('tenantUsers.0.role', 'Tenant')
                ->where('perms', ['Manage shops', 'Manage leases', 'Record payments', 'View reports', 'Manage users'])
                ->has('roles', 5)
                ->where('roles.0.name', 'Administrator')
                ->where('roles.0.on', [true, true, true, true, true])
                ->where('roles.1.name', 'Property Manager')
                ->where('roles.1.on', [true, true, true, true, false])
                ->where('roles.4.name', 'Tenant')
                ->where('roles.4.on', [false, false, false, false, false]),
        );
    }

    public function test_other_staff_do_not_receive_the_user_list(): void
    {
        $this->seed(DemoUsersSeeder::class);
        $manager = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();

        // Zone managers cannot open the page at all; other staff get it without the list.
        $this->actingAs($manager)->get('/configuration/users')->assertForbidden();
        $manager->update(['role_id' => \App\Models\Role::where('name', 'Accountant')->value('id')]);

        $this->actingAs($manager->fresh())->get('/configuration/users')->assertInertia(
            fn (Assert $page) => $page->where('canManageUsers', false)->where('users', [])->where('tenantUsers', [])->where('roles', []),
        );
    }

    public function test_signing_in_records_the_last_active_time(): void
    {
        $user = User::factory()->create();
        $this->assertNull($user->last_seen_at);

        $this->freezeTime();
        $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password']);
        $this->assertNull($user->fresh()->last_seen_at, 'the password step alone does not sign in');

        auth()->login($user);

        $this->assertEquals(now()->startOfSecond(), $user->fresh()->last_seen_at->startOfSecond());
    }
}
