<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Database\Seeders\DemoOperationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DatabaseBackedScreensTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string}> */
    public static function screens(): array
    {
        return ['dashboard' => ['/dashboard'], 'stats' => ['/stats'], 'collections' => ['/collections'], 'activity' => ['/activity']];
    }

    #[DataProvider('screens')]
    public function test_screen_receives_its_data_from_the_database(string $url): void
    {
        $this->seed(DemoOperationsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();

        $this->actingAs($admin)->get($url)->assertInertia(fn (Assert $p) => $p
            ->has('dbZones')->has('dbShops')->has('dbTenants')->has('dbLeases')->has('dbInvoices')->has('dbReceipts')
            ->where('dbActingUser.id', (string) $admin->id)
            ->where('dbActingUser.role', 'Administrator'));
    }

    public function test_tenants_carry_their_last_sign_in_and_login_log(): void
    {
        $this->seed(DemoOperationsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $tenantUser = User::whereHas('tenant')->firstOrFail();
        ActivityLog::create(['user_id' => $tenantUser->id, 'action' => 'auth.login', 'description' => 'Signed in', 'ip_address' => '10.0.0.1', 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120']);

        $this->actingAs($admin)->get('/tenants')->assertInertia(fn (Assert $p) => $p
            ->where('dbTenants', fn ($tenants) => collect($tenants)->contains(fn ($t) => ($t['logins'][0]['ip'] ?? null) === '10.0.0.1' && $t['logins'][0]['device'] === 'Chrome · Windows')));
    }

    public function test_the_profile_activity_comes_from_the_activity_log(): void
    {
        $this->seed(DemoOperationsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        ActivityLog::create(['user_id' => $admin->id, 'action' => 'shop.created', 'description' => 'Added shop Z-99']);

        $this->actingAs($admin)->get('/configuration/profile')->assertInertia(fn (Assert $p) => $p
            ->where('activity.0.action', 'Added shop Z-99')->where('activity.0.kind', 'shops'));
    }

    public function test_the_activity_page_reads_the_activity_log_table(): void
    {
        $this->seed(DemoOperationsSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        ActivityLog::query()->delete();
        ActivityLog::create(['user_id' => $admin->id, 'action' => 'invoice.created', 'description' => 'Issued invoice INV-9 for shop A-01', 'properties' => ['amount_due' => 5000, 'invoice' => 'INV-9']]);
        ActivityLog::create(['user_id' => $admin->id, 'action' => 'auth.login', 'description' => 'Signed in']);

        $this->actingAs($admin)->get('/activity')->assertInertia(fn (Assert $p) => $p
            ->has('dbActivity', 1)
            ->where('dbActivity.0.title', 'Issued invoice INV-9 for shop A-01')
            ->where('dbActivity.0.kind', 'invoice')
            ->where('dbActivity.0.shop', 'A-01')
            ->where('dbActivity.0.amount', 5000)
            ->where('dbActivity.0.by', $admin->name));
    }
}
