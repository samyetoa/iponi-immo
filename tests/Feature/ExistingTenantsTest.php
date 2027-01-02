<?php

namespace Tests\Feature;

use App\Enums\ShopStatus;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Role;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;
use App\Services\InvoiceGenerator;
use App\Services\Sms\SmsSender;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ExistingTenantsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var object{sent: list<array{string, string}>} */
    private object $sms;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 10:00:00');
        $this->seed(DemoUsersSeeder::class);
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $this->sms = new class implements SmsSender
        {
            /** @var list<array{string, string}> */
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }
        };
        $this->app->instance(SmsSender::class, $this->sms);

        $zone = Zone::firstOrCreate(['slug' => 'z'], ['name' => 'Marché', 'town' => 'Douala', 'lat' => 4, 'lng' => 9]);
        foreach (['A-001', 'A-002', 'A-003'] as $code) {
            Shop::create(['zone_id' => $zone->id, 'code' => $code, 'area_sqm' => 20, 'monthly_rent' => 20000, 'status' => ShopStatus::Available, 'amenities' => []]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function row(array $overrides = []): array
    {
        return [
            'shopCode' => 'A-001', 'businessName' => 'Boutique Mballa', 'contactName' => 'Marie Ngo', 'phone' => '677 98 76 54',
            'language' => 'fr', 'activity' => 'Clothing', 'monthlyRent' => '20 000', 'billingCycle' => 'Monthly',
            'startDate' => '01/03/2023', 'paidUpTo' => '2026-12', 'oldDebt' => '60000', 'debtDueDate' => '2027-01-01',
            'note' => 'Rent Aug–Oct 2026 unpaid', 'caution' => '40000', ...$overrides,
        ];
    }

    public function test_an_existing_tenant_is_entered_with_an_opening_balance_and_no_sms(): void
    {
        $this->actingAs($this->admin)->post('/configuration/existing-tenants', ['rows' => [$this->row()]])
            ->assertSessionHasNoErrors();

        $lease = Lease::with('tenant.user')->sole();
        $this->assertSame('2023-03-01', $lease->start_date->toDateString());
        $this->assertSame('2026-12-31', $lease->billed_until->toDateString());
        $this->assertSame(40000, (int) $lease->security_deposit);
        $this->assertSame('+237677987654', $lease->tenant->user->phone);

        $opening = Invoice::sole();
        $this->assertSame('opening', $opening->kind);
        $this->assertSame(60000, (int) $opening->amount_due);
        $this->assertSame('2027-01-01', $opening->due_date->toDateString());
        $this->assertSame([], $this->sms->sent);
    }

    public function test_billing_starts_after_paid_up_to_and_never_bills_the_past(): void
    {
        $this->actingAs($this->admin)->post('/configuration/existing-tenants', [
            'rows' => [$this->row(), $this->row(['shopCode' => 'A-002', 'phone' => '699000111', 'businessName' => 'Atelier Kamga', 'oldDebt' => '0'])],
        ])->assertSessionHasNoErrors();

        app(InvoiceGenerator::class)->run(Carbon::parse('2027-01-15'));

        $rent = Invoice::whereNull('kind')->orderBy('id')->get();
        $this->assertCount(2, $rent, 'one January invoice per shop, nothing for 2023–2026');
        $this->assertTrue($rent->every(fn (Invoice $i) => $i->period_start->toDateString() === '2027-01-01'));
    }

    public function test_months_paid_in_advance_are_not_billed(): void
    {
        // Paid up to June 2027 and owes nothing: no invoice before July 2027.
        $this->actingAs($this->admin)->post('/configuration/existing-tenants', ['rows' => [$this->row(['paidUpTo' => '2027-06', 'oldDebt' => '0'])]])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, Invoice::count());

        app(InvoiceGenerator::class)->run(Carbon::parse('2027-03-15'));
        $this->assertSame(0, Invoice::count());

        app(InvoiceGenerator::class)->run(Carbon::parse('2027-07-15'));
        $this->assertSame(['2027-07-01'], Invoice::pluck('period_start')->map->toDateString()->all());
    }

    public function test_one_wrong_row_saves_nothing_and_says_which_row(): void
    {
        $tenants = Tenant::count();

        $this->actingAs($this->admin)->post('/configuration/existing-tenants', [
            'rows' => [$this->row(), $this->row(['shopCode' => 'Z-999', 'phone' => '699000222'])],
        ])->assertSessionHasErrors('rows.1.shopCode');

        $this->assertSame(0, Lease::count());
        $this->assertSame($tenants, Tenant::count());
    }

    public function test_the_same_new_tenant_on_two_rows_gets_one_account_and_two_shops(): void
    {
        $this->actingAs($this->admin)->post('/configuration/existing-tenants', [
            'rows' => [$this->row(), $this->row(['shopCode' => 'A-002', 'phone' => '+237677987654', 'oldDebt' => ''])],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Tenant::whereHas('user', fn ($q) => $q->where('phone', '+237677987654'))->count());
        $this->assertSame(2, Lease::count());
        $this->assertSame(1, Invoice::count());
    }

    public function test_sign_in_details_are_texted_on_request(): void
    {
        $this->actingAs($this->admin)->post('/configuration/existing-tenants', ['rows' => [$this->row()]]);
        $tenant = Lease::sole()->tenant;

        $this->actingAs($this->admin)->post('/configuration/existing-tenants/sign-in', ['tenants' => [$tenant->slug]])
            ->assertSessionHasNoErrors();

        $this->assertCount(1, $this->sms->sent);
        $this->assertSame('+237677987654', $this->sms->sent[0][0]);
        $this->assertNotNull($tenant->fresh()->sign_in_sent_at);
        $this->assertTrue($tenant->user->fresh()->must_change_password);
    }

    public function test_only_administrators_can_enter_existing_tenants(): void
    {
        $manager = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Zone Manager'])->id]);

        $this->actingAs($manager)->get('/configuration/existing-tenants')->assertForbidden();
        $this->actingAs($manager)->post('/configuration/existing-tenants', ['rows' => [$this->row()]])->assertForbidden();
        $this->assertSame(0, Lease::count());

        foreach (['Accountant', 'Collector', 'Tenant'] as $role) {
            $other = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => $role])->id]);
            // Refused (403), or for a tenant sent back to their own portal (302): never the page.
            $this->assertContains($this->actingAs($other)->get('/configuration/existing-tenants')->status(), [302, 403], $role);
            $this->assertContains($this->actingAs($other)->post('/configuration/existing-tenants/sign-in', ['tenants' => ['x']])->status(), [302, 403], $role);
        }
    }

    public function test_the_page_lists_what_was_entered(): void
    {
        $this->actingAs($this->admin)->post('/configuration/existing-tenants', ['rows' => [$this->row()]]);

        $this->actingAs($this->admin)->get('/configuration/existing-tenants')
            ->assertInertia(fn ($page) => $page->component('manager/ExistingTenants')
                ->where('entered.0.shopCode', 'A-001')
                ->where('entered.0.opening.due', 60000)
                ->has('freeShops', 2));
    }

    public function test_only_the_end_of_lease_and_the_debt_are_needed(): void
    {
        $this->actingAs($this->admin)->post('/configuration/existing-tenants', ['rows' => [$this->row(['startDate' => '', 'paidUpTo' => '2027-06'])]])
            ->assertSessionHasNoErrors();

        $lease = Lease::firstOrFail();
        $this->assertSame(['2026-12-01', '2027-06-30'], [$lease->start_date->toDateString(), $lease->billed_until->toDateString()]);
        $this->assertSame(60000, (int) Invoice::sole()->amount_due);

        $this->actingAs($this->admin)->patch("/configuration/existing-tenants/{$lease->id}", $this->row(['startDate' => '', 'paidUpTo' => '2026-09']))
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-09-01', $lease->refresh()->start_date->toDateString());
    }

    public function test_a_lease_already_ended_is_not_billed_backwards_and_keeps_its_end_date(): void
    {
        $this->actingAs($this->admin)->post('/configuration/existing-tenants', ['rows' => [$this->row(['startDate' => '', 'paidUpTo' => '2026-09'])]])
            ->assertSessionHasNoErrors();

        $lease = Lease::firstOrFail();
        $this->assertSame(['2026-09-30', '2026-12-31'], [$lease->end_date->toDateString(), $lease->billed_until->toDateString()]);
        $this->assertTrue($lease->startUnknown());
        $this->assertTrue($lease->tenant->joinedUnknown());

        // Billing goes on after the end of lease, from next month only.
        Carbon::setTestNow('2027-02-15');
        app(InvoiceGenerator::class)->run();
        $this->assertSame(['2027-01-01', '2027-02-01'], Invoice::whereNull('kind')->orWhere('kind', '!=', 'opening')
            ->orderBy('period_start')->get()->map(fn (Invoice $i) => $i->period_start->toDateString())->all());

        // Saving again with the same end of lease moves nothing.
        $this->actingAs($this->admin)->patch("/configuration/existing-tenants/{$lease->id}", $this->row(['startDate' => '', 'paidUpTo' => '2026-09']))
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-12-31', $lease->refresh()->billed_until->toDateString());
        $this->assertTrue($lease->startUnknown());
    }

    public function test_everything_recorded_for_an_existing_tenant_can_be_edited(): void
    {
        $this->actingAs($this->admin)->post('/configuration/existing-tenants', ['rows' => [$this->row()]])->assertSessionHasNoErrors();
        $lease = Lease::firstOrFail();

        $this->actingAs($this->admin)->patch("/configuration/existing-tenants/{$lease->id}", $this->row([
            'shopCode' => 'A-002', 'contactName' => 'Marie Ngono', 'phone' => '677 00 11 22', 'email' => 'marie@example.com',
            'monthlyRent' => '25000', 'paidUpTo' => '2027-03', 'oldDebt' => '45000', 'caution' => '50000',
            'activity' => 'Shoes', 'note' => 'Corrected',
        ]))->assertSessionHasNoErrors();

        $lease->refresh();
        $this->assertSame(['A-002', 25000, '2027-03-31', 50000, 'Shoes'], [
            $lease->shop->code, $lease->monthly_rent, $lease->billed_until->toDateString(), (int) $lease->security_deposit, $lease->activity,
        ]);
        $this->assertSame(['Marie Ngono', '+237677001122', 'marie@example.com'], [
            $lease->tenant->contact_name, $lease->tenant->user->phone, $lease->tenant->user->email,
        ]);
        $opening = Invoice::where('lease_id', $lease->id)->sole();
        $this->assertSame(45000, (int) $opening->amount_due);
        $this->assertStringEndsWith(': Corrected', $opening->items()->sole()->description);
        $this->assertSame(ShopStatus::Available, Shop::where('code', 'A-001')->firstOrFail()->status);

        // A debt recorded by mistake can be removed, but not one with money on it.
        $opening->update(['amount_paid' => 10000]);
        $this->actingAs($this->admin)->patch("/configuration/existing-tenants/{$lease->id}", $this->row(['shopCode' => 'A-002', 'oldDebt' => '0']))
            ->assertSessionHasErrors('oldDebt');
        $opening->update(['amount_paid' => 0]);
        $this->actingAs($this->admin)->patch("/configuration/existing-tenants/{$lease->id}", $this->row(['shopCode' => 'A-002', 'oldDebt' => '0']))
            ->assertSessionHasNoErrors();
        $this->assertSame(0, Invoice::where('lease_id', $lease->id)->where('kind', 'opening')->count());
    }
}
