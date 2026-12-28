<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Sms\SmsSender;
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
        $manager->update(['role_id' => Role::where('name', 'Accountant')->value('id')]);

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

    public function test_a_new_user_is_texted_their_password(): void
    {
        $this->seed(DemoUsersSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $sms = new class implements SmsSender
        {
            /** @var list<array{string, string}> */
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }
        };
        $this->app->instance(SmsSender::class, $sms);

        $this->actingAs($admin)->post('/configuration/users', [
            'name' => 'Paul Mbarga', 'email' => 'paul@example.cm', 'phone' => '+237 600 00 03 33',
            'role' => 'Accountant', 'password' => 'Secret#2026', 'active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(User::where('phone', '+237600000333')->exists());
        $this->assertCount(1, $sms->sent);
        $this->assertSame('+237600000333', $sms->sent[0][0]);
        $this->assertStringContainsString('Secret#2026', $sms->sent[0][1]);
    }

    public function test_the_active_switch_is_saved_even_for_an_account_without_a_phone(): void
    {
        $this->seed(DemoUsersSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $staff = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();
        $staff->update(['active' => false, 'phone' => null]);

        $this->actingAs($admin)->post('/configuration/users/active', ['ids' => [$staff->id], 'active' => true])->assertSessionHasNoErrors();
        $this->assertTrue($staff->fresh()->active);

        $this->actingAs($admin)->post('/configuration/users/active', ['ids' => [$staff->id], 'active' => false])->assertSessionHasNoErrors();
        $this->assertFalse($staff->fresh()->active);

        // Not your own account.
        $this->actingAs($admin)->post('/configuration/users/active', ['ids' => [$admin->id], 'active' => false])->assertSessionHasErrors('active');
        $this->assertTrue($admin->fresh()->active);
    }

    public function test_a_role_picked_from_the_list_is_saved(): void
    {
        $this->seed(DemoUsersSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $staff = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();

        $this->actingAs($admin)->post("/configuration/users/{$staff->id}/role", ['role' => 'Accountant'])->assertSessionHasNoErrors();
        $this->assertSame('Accountant', $staff->fresh()->role->name);

        $this->actingAs($admin)->post("/configuration/users/{$admin->id}/role", ['role' => 'Accountant'])->assertSessionHasErrors('role');
        $this->assertSame('Administrator', $admin->fresh()->role->name);
    }

    public function test_a_user_is_texted_their_new_password_only_when_it_changes(): void
    {
        $this->seed(DemoUsersSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $staff = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();
        $sms = new class implements SmsSender
        {
            /** @var list<array{string, string}> */
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }
        };
        $this->app->instance(SmsSender::class, $sms);
        $details = ['name' => $staff->name, 'email' => $staff->email, 'phone' => '+237 600 00 04 44'];

        // Details only: no SMS.
        $this->actingAs($admin)->patch("/configuration/users/{$staff->id}", $details + ['password' => ''])->assertSessionHasNoErrors();
        $this->assertCount(0, $sms->sent);

        // New password: texted to the user's phone.
        $this->actingAs($admin)->patch("/configuration/users/{$staff->id}", $details + ['password' => 'NewPass#2026'])->assertSessionHasNoErrors();
        $this->assertCount(1, $sms->sent);
        $this->assertSame('+237600000444', $sms->sent[0][0]);
        $this->assertStringContainsString('NewPass#2026', $sms->sent[0][1]);
    }
}
