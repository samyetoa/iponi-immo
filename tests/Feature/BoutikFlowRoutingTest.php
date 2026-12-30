<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BoutikFlowRoutingTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> */
    public static function screens(): array
    {
        return [
            'overview' => ['/dashboard', 'manager/Overview', 'manager', 'overview'],
            'agenda' => ['/agenda', 'manager/Agenda', 'manager', 'agenda'],
            'activity' => ['/activity', 'manager/Activity', 'manager', 'activity'],
            'shops' => ['/shops', 'manager/Shops', 'manager', 'shops'],
            'tenants' => ['/tenants', 'manager/Tenants', 'manager', 'tenants'],
            'leases' => ['/subscriptions', 'manager/Leases', 'manager', 'leases'],
            'billing' => ['/invoices', 'manager/Billing', 'manager', 'billing'],
            'receipts' => ['/receipts', 'manager/Receipts', 'manager', 'receipts'],
            'rep collection' => ['/reports/collection', 'manager/Report', 'manager', 'rep-collection'],
            'rep aging' => ['/reports/aging', 'manager/Report', 'manager', 'rep-aging'],
            'rep statement' => ['/reports/statement', 'manager/Report', 'manager', 'rep-statement'],
            'stats' => ['/stats', 'manager/Stats', 'manager', 'stats'],
            'settings' => ['/configuration/general', 'manager/Settings', 'manager', 'settings'],
            'profile' => ['/configuration/profile', 'manager/Profile', 'manager', 'profile'],
            'users' => ['/configuration/users', 'manager/Users', 'manager', 'roles'],
            'tenant dashboard' => ['/tenant', 'tenant/Dashboard', 'tenant', 'dashboard'],
            'tenant shops' => ['/tenant/shops', 'tenant/Shops', 'tenant', 'my-shops'],
            'tenant invoices' => ['/tenant/invoices', 'tenant/Invoices', 'tenant', 'invoices'],
            'tenant receipts' => ['/tenant/receipts', 'tenant/Receipts', 'tenant', 'receipts'],
        ];
    }

    /** An account that belongs to the given portal: a tenant, or an administrator (who may open every manager screen). */
    private function account(string $portal): User
    {
        $role = Role::firstOrCreate(['name' => $portal === 'tenant' ? 'Tenant' : 'Administrator']);

        return User::factory()->create(['role_id' => $role->id]);
    }

    #[DataProvider('screens')]
    public function test_screen_renders_its_inertia_page(string $url, string $component, string $role, string $tab): void
    {
        $this->actingAs($this->account($role))
            ->get($url)
            ->assertInertia(fn (Assert $page) => $page->component($component)->where('role', $role)->where('tab', $tab));
    }

    public function test_list_filter_is_passed_to_the_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/invoices?filter=Overdue')
            ->assertInertia(fn (Assert $page) => $page->where('filter', 'Overdue'));
    }

    #[DataProvider('details')]
    public function test_detail_page_gets_its_id(string $url, string $component, string $prop): void
    {
        $this->actingAs($this->account(str_starts_with($url, '/tenant/') ? 'tenant' : 'manager'))
            ->get($url)
            ->assertInertia(fn (Assert $page) => $page->component($component)->where($prop, 'abc'));
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function details(): array
    {
        return [
            'tenant' => ['/tenants/abc', 'manager/Tenants', 'tenantId'],
            'shop' => ['/shops/abc', 'manager/Shops', 'shopId'],
            'receipt' => ['/receipts/abc', 'manager/Receipts', 'receiptId'],
            'pay' => ['/invoices/abc/pay', 'manager/Billing', 'invoiceId'],
            'tenant receipt' => ['/tenant/receipts/abc', 'tenant/Receipts', 'receiptId'],
            'tenant pay' => ['/tenant/invoices/abc/pay', 'tenant/Invoices', 'invoiceId'],
        ];
    }

    public function test_unknown_report_kind_is_404(): void
    {
        $this->actingAs($this->account('manager'))->get('/reports/nope')->assertNotFound();
        // An account without a role has no "View reports" permission.
        $this->actingAs(User::factory()->create())->get('/reports/aging')->assertForbidden();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/shops')->assertRedirect(route('login'));
    }

    public function test_report_pages_get_the_catalog_from_the_database(): void
    {
        $this->actingAs($this->account('manager'))->get('/reports/aging')->assertInertia(fn ($p) => $p
            ->component('manager/Report')->where('kind', 'aging')
            ->has('dbZones')->has('dbShops')->has('dbTenants')->has('dbLeases')->has('dbInvoices')->has('dbReceipts'));
    }

    public function test_the_agenda_gets_the_catalog_from_the_database(): void
    {
        $this->actingAs(User::factory()->create())->get('/agenda')->assertInertia(fn ($p) => $p
            ->component('manager/Agenda')
            ->has('dbZones')->has('dbShops')->has('dbTenants')->has('dbLeases')->has('dbInvoices')->has('dbReceipts'));
    }
}
