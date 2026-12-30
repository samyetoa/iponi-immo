<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Temporary passwords, admin-set password rules, and who may touch administrator accounts. */
class PasswordAndRoleSecurityTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->app->instance(SmsSender::class, new class($this->sent) implements SmsSender
        {
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $message): void
            {
                $this->sent[] = $message;
            }
        });
    }

    private function user(string $role, array $attrs = []): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->value('id'), 'active' => true, ...$attrs]);
    }

    /** A role that has "Manage users" without being Administrator. */
    private function userManager(): User
    {
        $role = Role::create(['name' => 'HR', 'description' => '', 'color' => '#000000']);
        $role->permissions()->sync(\App\Models\Permission::where('name', 'Manage users')->pluck('id'));

        return User::factory()->create(['role_id' => $role->id, 'active' => true]);
    }

    private function switchPermission(User $as, string $role, string $permission, bool $on): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as->fresh())->post('/configuration/roles/permissions', ['role' => $role, 'permission' => $permission, 'on' => $on]);
    }

    public function test_an_administrator_switches_role_permissions_and_they_take_effect(): void
    {
        $admin = $this->user('Administrator');
        $accountant = $this->user('Accountant');
        $this->actingAs($accountant->fresh())->get('/stats')->assertOk();
        $this->actingAs($accountant->fresh())->get('/reports/collection')->assertOk();

        $this->switchPermission($admin, 'Accountant', 'View reports', false)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('activity_logs', ['action' => 'role.permission', 'user_id' => $admin->id]);
        foreach (['/stats', '/collections', '/collections/report/pdf', '/reports/collection', '/shops/occupancy/pdf'] as $url) {
            $this->actingAs($accountant->fresh())->get($url)->assertForbidden();
        }

        $this->switchPermission($admin, 'Accountant', 'View reports', true)->assertSessionHasNoErrors();
        $this->actingAs($accountant->fresh())->get('/stats')->assertOk();

        $this->switchPermission($admin, 'Accountant', 'Manage users', true)->assertSessionHasNoErrors();
        $this->actingAs($accountant->fresh())->get('/configuration/users')
            ->assertInertia(fn ($page) => $page->where('canManageUsers', true)
                ->where('dbActingUser.permissions', ['Record payments', 'View reports', 'Manage users'])
                ->where('roles.2.editable', [false, false, false, false, false]));
    }

    public function test_only_administrators_switch_permissions_and_fixed_ones_stay(): void
    {
        $admin = $this->user('Administrator');
        foreach ([$this->userManager(), $this->user('Accountant'), $this->user('Property Manager')] as $other) {
            $this->switchPermission($other, 'Viewer', 'Manage shops', true)->assertForbidden();
        }
        $this->assertFalse(Role::where('name', 'Viewer')->firstOrFail()->hasPermission('Manage shops'));

        $this->switchPermission($admin, 'Administrator', 'Manage users', false)->assertSessionHasErrors('permission');
        $this->switchPermission($admin, 'Tenant', 'Manage users', true)->assertSessionHasErrors('permission');
        $this->switchPermission($admin, 'Property Manager', 'Manage users', true)->assertSessionHasErrors('permission');
        $this->switchPermission($admin, 'Accountant', 'Fly', true)->assertSessionHasErrors('permission');
    }

    public function test_seeding_again_keeps_the_permissions_administrators_chose(): void
    {
        $this->switchPermission($this->user('Administrator'), 'Accountant', 'Manage shops', true)->assertSessionHasNoErrors();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue(Role::where('name', 'Accountant')->firstOrFail()->hasPermission('Manage shops'));
    }

    public function test_a_texted_password_is_temporary_and_must_be_changed_first(): void
    {
        $admin = $this->user('Administrator');
        $this->actingAs($admin)->post('/configuration/users', [
            'name' => 'New Staff', 'email' => 'new@staff.cm', 'phone' => '677123456', 'role' => 'Accountant', 'password' => 'Temporary99',
        ])->assertSessionHasNoErrors();

        $staff = User::where('email', 'new@staff.cm')->firstOrFail();
        $this->assertTrue($staff->must_change_password);
        $this->assertStringContainsString('Temporary99', end($this->sent));

        // Every page sends them to their profile, writes included; the profile page itself stays open.
        $this->actingAs($staff)->get('/dashboard')->assertRedirect(route('configuration.profile'));
        $this->actingAs($staff)->post('/invoices', [])->assertRedirect(route('configuration.profile'));
        $this->actingAs($staff)->get('/configuration/profile')->assertOk();

        // The temporary password cannot be kept as the new one.
        $this->actingAs($staff)->put('/configuration/profile/password', [
            'current_password' => 'Temporary99', 'password' => 'Temporary99', 'password_confirmation' => 'Temporary99',
        ])->assertSessionHasErrors('password');

        $this->actingAs($staff)->put('/configuration/profile/password', [
            'current_password' => 'Temporary99', 'password' => 'MyOwnPass77', 'password_confirmation' => 'MyOwnPass77',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($staff->fresh()->must_change_password);
        $this->actingAs($staff->fresh())->get('/dashboard')->assertOk();
    }

    public function test_a_password_reset_by_an_administrator_is_temporary_too(): void
    {
        $admin = $this->user('Administrator');
        $staff = $this->user('Accountant');

        $this->actingAs($admin)->patch("/configuration/users/{$staff->id}", [
            'name' => $staff->name, 'email' => $staff->email, 'phone' => $staff->phone, 'password' => 'ResetPass42',
        ])->assertSessionHasNoErrors();

        $this->assertTrue($staff->fresh()->must_change_password);
        $this->assertStringContainsString('temporary password ResetPass42', end($this->sent));
    }

    public function test_only_an_administrator_resets_a_tenants_forgotten_password(): void
    {
        // No email address: the new password goes out by SMS.
        $tenant = $this->user('Tenant', ['email' => 'reset'.User::NO_EMAIL_DOMAIN]);
        $url = "/configuration/users/{$tenant->id}";
        $body = ['name' => $tenant->name, 'email' => $tenant->email, 'phone' => $tenant->phone, 'password' => 'ResetPass42'];

        $this->actingAs($this->userManager())->patch($url, $body)->assertForbidden();
        $this->assertFalse(Hash::check('ResetPass42', $tenant->fresh()->password));

        $this->actingAs($this->user('Administrator'))->patch($url, $body)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('ResetPass42', $tenant->fresh()->password));
        $this->assertTrue($tenant->fresh()->must_change_password);
        $this->assertStringContainsString('ResetPass42', end($this->sent));
    }

    public function test_a_tenant_with_a_temporary_password_is_sent_to_the_tenant_profile(): void
    {
        $tenant = $this->user('Tenant', ['must_change_password' => true]);

        $this->actingAs($tenant)->get('/tenant/invoices')->assertRedirect(route('tenant.profile'));
        $this->actingAs($tenant)->get('/tenant/profile')->assertOk();
    }

    public function test_an_administrator_cannot_set_a_password_that_breaks_the_rules(): void
    {
        $admin = $this->user('Administrator');

        $this->actingAs($admin)->post('/configuration/users', [
            'name' => 'Weak', 'email' => 'weak@x.cm', 'phone' => '677999000', 'role' => 'Accountant', 'password' => '1234',
        ])->assertSessionHasErrors('password');

        $this->assertNull(User::where('email', 'weak@x.cm')->first());
    }

    public function test_manage_users_alone_cannot_create_or_take_over_an_administrator(): void
    {
        $hr = $this->userManager();
        $admin = $this->user('Administrator');

        $this->actingAs($hr)->post('/configuration/users', [
            'name' => 'Sneaky', 'email' => 'sneaky@x.cm', 'phone' => '677555111', 'role' => 'Administrator', 'password' => 'Password123',
        ])->assertForbidden();
        $this->actingAs($hr)->patch("/configuration/users/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'phone' => '677555222', 'password' => 'Hijacked123',
        ])->assertForbidden();
        $this->actingAs($hr)->post("/configuration/users/{$admin->id}/role", ['role' => 'Viewer'])->assertForbidden();
        $this->actingAs($hr)->post('/configuration/users/active', ['ids' => [$admin->id], 'active' => false])->assertForbidden();

        $other = $this->user('Viewer');
        $this->actingAs($hr)->post("/configuration/users/{$other->id}/role", ['role' => 'Administrator'])->assertForbidden();

        // Non-administrator accounts stay theirs to manage.
        $this->actingAs($hr)->post("/configuration/users/{$other->id}/role", ['role' => 'Accountant'])->assertSessionHasNoErrors();
        $this->assertSame('Accountant', $other->fresh()->role->name);
        $this->assertNull(User::where('email', 'sneaky@x.cm')->first());
        $this->assertTrue($admin->fresh()->active);
    }

    public function test_read_only_accounts_cannot_change_issues_or_work_orders(): void
    {
        $viewer = $this->user('Viewer');
        $this->actingAs($viewer)->post('/issues', [])->assertForbidden();
        $this->actingAs($viewer)->post('/operations', [])->assertForbidden();

        // Other staff may create work orders: their request reaches validation (empty form) instead of being refused.
        $accountant = $this->user('Accountant');
        $this->actingAs($accountant)->post('/operations', [])->assertSessionHasErrors('title');
        // Issues are opened by administrators only.
        $this->actingAs($accountant)->post('/issues', [])->assertForbidden();
    }

    public function test_unknown_phones_cost_one_hash_like_known_ones(): void
    {
        $this->post('/login', ['phone' => '677000001', 'password' => 'x']);
        $key = 'login-dummy-hash:'.config('hashing.driver').':'.config('hashing.bcrypt.rounds');
        $first = Cache::get($key);
        $this->assertNotNull($first);

        // The dummy hash is made once and reused, not recomputed on each attempt.
        $this->post('/login', ['phone' => '677000002', 'password' => 'x']);
        $this->assertSame($first, Cache::get($key));
    }

    public function test_a_deactivated_account_gets_no_sms_code(): void
    {
        $user = $this->user('Accountant', ['active' => false]);

        $this->post('/login', ['phone' => $user->phone, 'password' => 'password'])->assertSessionHasErrors('phone');

        $this->assertSame([], $this->sent);
        $this->assertGuest();
    }
}
