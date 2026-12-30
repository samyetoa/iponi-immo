<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PortalAccessTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(?string $role): User
    {
        return User::factory()->create([
            'role_id' => $role ? Role::firstOrCreate(['name' => $role])->id : null,
        ]);
    }

    /** @return array<string, array{0: string}> */
    public static function managerUrls(): array
    {
        return [
            'dashboard' => ['/dashboard'], 'shops' => ['/shops'], 'invoices' => ['/invoices'],
            'receipts' => ['/receipts'], 'users' => ['/configuration/users'], 'reports' => ['/reports/aging'],
        ];
    }

    /** @return array<string, array{0: string}> */
    public static function tenantUrls(): array
    {
        return [
            'dashboard' => ['/tenant'], 'shops' => ['/tenant/shops'], 'invoices' => ['/tenant/invoices'],
            'receipts' => ['/tenant/receipts'], 'pay' => ['/tenant/invoices/1/pay'],
        ];
    }

    #[DataProvider('managerUrls')]
    public function test_a_tenant_cannot_open_the_manager_workspace(string $url): void
    {
        $this->actingAs($this->userWithRole('Tenant'))->get($url)->assertRedirect(route('tenant.dashboard'));
    }

    /** A lost or wrong role must not turn a tenant into staff: the tenant record alone keeps them out. */
    public function test_a_tenant_record_keeps_the_account_out_whatever_its_role(): void
    {
        foreach ([null, 'Property Manager', 'Administrator'] as $role) {
            $user = $this->userWithRole($role);
            Tenant::create(['user_id' => $user->id, 'business_name' => 'B', 'contact_name' => 'C', 'joined_date' => '2026-01-01']);

            $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('tenant.dashboard'));
        }
    }

    /** Every route of the manager workspace, so a new one can never be left open to tenants. */
    public function test_tenants_are_refused_on_every_manager_route(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array('portal:manager', $r->gatherMiddleware(), true));
        $this->assertGreaterThan(50, $routes->count());
        $this->withoutMiddleware(SubstituteBindings::class);
        $this->actingAs($this->userWithRole('Tenant'));

        foreach ($routes as $route) {
            $method = $route->methods()[0];
            $response = $this->call($method, '/'.preg_replace('/\{[^}]+\}/', '1', str_replace('{month}', '2026-01', $route->uri())));
            $method === 'GET' ? $response->assertRedirect(route('tenant.dashboard')) : $response->assertForbidden();
        }
    }

    public function test_a_tenant_account_cannot_be_given_a_staff_role(): void
    {
        $tenant = $this->userWithRole('Tenant');
        Role::firstOrCreate(['name' => 'Property Manager']);

        $this->actingAs($this->userWithRole('Administrator'))->patch("/configuration/users/{$tenant->id}", [
            'name' => $tenant->name, 'email' => $tenant->email, 'phone' => $tenant->phone, 'role' => 'Property Manager',
        ])->assertSessionHasErrors('role');
        $this->assertSame('Tenant', $tenant->fresh()->role->name);
    }

    #[DataProvider('tenantUrls')]
    public function test_managers_and_admins_cannot_open_the_tenant_portal(string $url): void
    {
        foreach (['Administrator', 'Property Manager', null] as $role) {
            $this->actingAs($this->userWithRole($role))->get($url)->assertRedirect(route('dashboard'));
        }
    }

    public function test_the_shared_portal_prop_matches_the_account(): void
    {
        $this->actingAs($this->userWithRole('Tenant'))->get('/tenant')
            ->assertInertia(fn (Assert $page) => $page->where('auth.portal', 'tenant'));

        $this->actingAs($this->userWithRole('Administrator'))->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('auth.portal', 'manager'));
    }

    public function test_settings_pages_stay_available_to_both_portals(): void
    {
        $this->actingAs($this->userWithRole('Tenant'))->get('/settings/profile')->assertOk();
        $this->actingAs($this->userWithRole('Administrator'))->get('/settings/profile')->assertOk();
    }

    public function test_each_account_lands_in_its_own_portal_after_the_phone_code_login(): void
    {
        $sent = [];
        $this->app->instance(SmsSender::class, new class($sent) implements SmsSender
        {
            /** @param  array<int, string>  $sent */
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $message): void
            {
                $this->sent[] = $message;
            }
        });

        foreach ([['Tenant', route('tenant.dashboard', absolute: false)], ['Property Manager', route('dashboard', absolute: false)]] as [$role, $expected]) {
            $user = $this->userWithRole($role);
            // No email address: the sign-in code is texted.
            $user->update(['email' => strtolower(str_replace(' ', '', $role)).User::NO_EMAIL_DOMAIN]);

            $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password'])->assertRedirect(route('login.code'));
            preg_match('/\b([A-Z0-9]{6})\b/', (string) end($sent), $m);

            $this->post(route('login.code.verify'), ['code' => $m[1]])->assertRedirect($expected);
            $this->assertAuthenticatedAs($user);

            $this->post(route('logout'));
        }
    }
}
