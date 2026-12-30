<?php

namespace Tests\Feature;

use App\Models\CommissionPayment;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DemoPaymentsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SeedsDatabaseOncePerClass;
use Tests\TestCase;

/** A commission month only exists once tenants paid rent in it (or a commission payment was recorded). */
class CommissionMonthsTest extends TestCase
{
    use SeedsDatabaseOncePerClass;

    protected string $seeder = DemoPaymentsSeeder::class;

    protected string $seedAt = '2026-12-24 12:00';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        Setting::put('app', [...Setting::get('app', []), 'commission' => 10]);
    }

    /** @return list<array<string, mixed>> */
    private function months(string $url = '/commissions'): array
    {
        $months = [];
        $this->actingAs($this->admin)->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$months) {
            $months = $page->toArray()['props']['months'];
        });

        return $months;
    }

    public function test_only_months_with_paid_rent_have_a_commission(): void
    {
        $months = $this->months();

        $this->assertNotEmpty($months);
        foreach ($months as $m) {
            $this->assertGreaterThan(0, $m['rentTotal'], "{$m['month']} is listed without any rent paid");
            $this->assertGreaterThan(0, $m['commission']);
        }
        $this->assertSame(count($months), count($this->months('/reports/commission')));
    }

    public function test_no_payments_means_no_commission(): void
    {
        CommissionPayment::query()->delete();
        Invoice::query()->update(['amount_paid' => 0]);

        $this->assertSame([], $this->months());
        $this->assertSame([], $this->months('/reports/commission'));
    }

    public function test_a_month_already_paid_stays_listed(): void
    {
        Invoice::query()->update(['amount_paid' => 0]);
        CommissionPayment::create(['month' => '2026-03', 'batch' => 'b', 'reference' => 'COM-TEST', 'amount' => 5000, 'due' => 5000, 'rent_total' => 50000, 'paid_at' => '2026-04-02', 'paid_by' => $this->admin->id]);

        $months = $this->months();
        $this->assertSame(['2026-03'], array_column($months, 'month'));
        $this->assertSame(5000, $months[0]['paid']);
    }
}
