<?php

namespace Tests\Feature;

use App\Mail\BillingEmail;
use App\Models\ActivityLog;
use App\Models\Lease;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Database\Seeders\DemoPaymentsSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SeedsDatabaseOncePerClass;
use Tests\TestCase;

class LeaseRentTest extends TestCase
{
    use SeedsDatabaseOncePerClass;

    protected string $seeder = DemoPaymentsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
    }

    private function payload(array $over = []): array
    {
        return [
            'shopId' => 'shop-a05', 'tenantId' => 'ten-techhub', 'monthlyRent' => 300000, 'billingCycle' => 'Monthly',
            'startDate' => '2026-12-15', 'securityDeposit' => 600000, 'activity' => 'Clothing', 'monthsUpfront' => 3, ...$over,
        ];
    }

    public function test_subscriptions_page_serves_database_data(): void
    {
        $this->actingAs($this->admin)->get('/subscriptions')->assertInertia(fn (Assert $p) => $p->has('dbLeases', 23)->has('dbTenants', 14)->has('dbShops', 28));
    }

    public function test_renting_a_shop_to_an_existing_tenant_creates_lease_invoice_and_logs(): void
    {
        $this->actingAs($this->admin)->post('/subscriptions', $this->payload())->assertSessionHasNoErrors();

        $lease = Lease::whereHas('shop', fn ($q) => $q->where('code', 'A-05'))->firstOrFail();
        $this->assertSame('ten-techhub', $lease->tenant->slug);
        $this->assertSame(1500000, $lease->invoices()->firstOrFail()->amount_due);
        // The 3 prepaid months are the invoice's period: the scheduler bills the next one on 1 March.
        $this->assertSame(['2026-12-01', '2027-02-28'], [$lease->invoices()->first()->period_start->toDateString(), $lease->invoices()->first()->period_end->toDateString()]);
        $this->assertSame('due_soon', Shop::where('code', 'A-05')->firstOrFail()->status->value);
        $this->assertTrue(ActivityLog::where('action', 'lease.created')->exists());
        $this->assertTrue(ActivityLog::where('action', 'invoice.created')->exists());
    }

    public function test_the_tenant_is_emailed_the_subscription_details(): void
    {
        config(['services.payment_mail_test_to' => null]);
        Mail::fake();

        $this->actingAs($this->admin)->post('/subscriptions', $this->payload())->assertSessionHasNoErrors();

        Mail::assertSent(BillingEmail::class, fn ($m) => str_contains($m->envelope()->subject, 'A-05')
            && count($m->attachments()) === 1 && $m->data['shop'] === 'A-05' && $m->data['months'] === 3 && $m->data['upfront'] === '1 500 000 FCFA');
    }

    public function test_the_tenant_is_texted_the_subscription_details(): void
    {
        $sms = new class implements SmsSender
        {
            /** @var list<string> */
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = $message;
            }
        };
        $this->app->instance(SmsSender::class, $sms);
        // No email address: this tenant is told by SMS.
        Tenant::where('slug', 'ten-techhub')->firstOrFail()->user->update(['phone' => '+237600000222', 'email' => 'techhub'.User::NO_EMAIL_DOMAIN]);

        $this->actingAs($this->admin)->post('/subscriptions', $this->payload())->assertSessionHasNoErrors();

        $this->assertTrue(collect($sms->sent)->contains(fn ($m) => str_contains($m, 'subscription for shop A-05 is registered') && str_contains($m, '1 500 000 FCFA')));
    }

    public function test_renting_puts_the_events_in_the_tenant_bell_and_they_can_be_read(): void
    {
        $user = Tenant::where('slug', 'ten-techhub')->firstOrFail()->user;
        $before = $user->notifications()->count();
        $this->assertSame(0, $user->unreadNotifications()->count()); // seeded history is already read

        $this->actingAs($this->admin)->post('/subscriptions', $this->payload())->assertSessionHasNoErrors();

        $new = $user->notifications()->latest()->limit($user->notifications()->count() - $before)->get();
        $this->assertSame(['invoice', 'lease'], $new->pluck('data.kind')->sort()->values()->all());
        $this->assertSame(2, $user->unreadNotifications()->count());

        $this->actingAs($user)->post('/notifications/'.$new->first()->id.'/read')->assertRedirect();
        $this->assertSame(1, $user->unreadNotifications()->count());

        $this->actingAs($user)->get('/tenant')->assertInertia(fn ($p) => $p->where('dbNotifications.unread', 1)->has('dbNotifications.items'));

        $this->actingAs($user)->post('/notifications/read-all')->assertRedirect();
        $this->assertSame(0, $user->unreadNotifications()->count());

        // Someone else's notification cannot be marked read.
        $other = $user->notifications()->first();
        $other->update(['read_at' => null]);
        $this->actingAs($this->admin)->post('/notifications/'.$other->id.'/read')->assertRedirect();
        $this->assertNull($other->fresh()->read_at);
    }

    public function test_a_new_tenant_account_is_created(): void
    {
        $this->actingAs($this->admin)->post('/subscriptions', $this->payload([
            'tenantId' => 'ten-new-shop-abc', 'newTenant' => ['businessName' => 'New Shop', 'contactName' => 'Ada Lo', 'phone' => '+237600000001', 'email' => 'ada@newshop.cm', 'category' => 'Retail', 'language' => 'fr'],
        ]))->assertSessionHasNoErrors();

        $tenant = Tenant::where('slug', 'ten-new-shop-abc')->firstOrFail();
        $this->assertSame('Tenant', $tenant->user->role->name);
        $this->assertSame('fr', $tenant->language);
        $this->assertSame('AL', $tenant->avatar_initials);
        $this->assertSame('+237600000001', $tenant->user->phone);
        $this->assertFalse(Hash::check('x', $tenant->user->password));

        $this->actingAs($this->admin)->post('/subscriptions', $this->payload([
            'shopId' => 'shop-a09', 'tenantId' => 'ten-no-phone', 'newTenant' => ['businessName' => 'No Phone', 'contactName' => 'Bo', 'email' => 'bo@x.cm', 'language' => 'en'],
        ]))->assertSessionHasErrors('newTenant.phone');
    }

    public function test_a_tenant_without_a_company_is_known_by_their_name(): void
    {
        $this->actingAs($this->admin)->post('/subscriptions', $this->payload([
            'tenantId' => 'ten-ada-lo-abc', 'newTenant' => ['businessName' => '', 'contactName' => 'Ada Lo', 'phone' => '+237600000009', 'category' => 'Retail', 'language' => 'en'],
        ]))->assertSessionHasNoErrors();

        $tenant = Tenant::where('slug', 'ten-ada-lo-abc')->firstOrFail();
        $this->assertSame('', $tenant->business_name);
        $this->assertDatabaseHas('activity_logs', ['action' => 'lease.created', 'description' => 'Rented shop A-05 to Ada Lo']);

        // The invoice PDF is made out to the person, with no second "Attn" line.
        $invoice = $tenant->invoices()->firstOrFail();
        $pdf = app(\App\Services\InvoicePdf::class)->render($invoice);
        $this->assertStringContainsString('Ada Lo', $pdf);
        $this->assertStringNotContainsString('Attn', $pdf);
    }

    public function test_the_tenant_name_is_used_even_when_there_is_a_company(): void
    {
        $tenant = Tenant::where('slug', 'ten-techhub')->with('user')->firstOrFail();
        $edit = ['businessName' => 'TechHub', 'contactName' => 'Paul Essomba', 'category' => 'Retail', 'language' => 'en', 'phone' => $tenant->user->phone, 'email' => $tenant->user->email];
        $this->actingAs($this->admin)->patch('/tenants/ten-techhub', $edit)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('activity_logs', ['action' => 'tenant.updated', 'description' => 'Updated tenant Paul Essomba']);
        $this->assertSame('Paul Essomba', $tenant->user->fresh()->name);

        // The company can be removed, the name cannot.
        $this->actingAs($this->admin)->patch('/tenants/ten-techhub', ['businessName' => null] + $edit)->assertSessionHasNoErrors();
        $this->assertSame('', $tenant->fresh()->business_name);
        $this->actingAs($this->admin)->patch('/tenants/ten-techhub', ['contactName' => ''] + $edit)->assertSessionHasErrors('contactName');
    }

    public function test_a_new_tenant_gets_their_password_by_sms_in_their_language(): void
    {
        $sent = [];
        $this->app->instance(SmsSender::class, new class($sent) implements SmsSender
        {
            /** @param  list<array{0: string, 1: string}>  $sent */
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }
        });

        $this->actingAs($this->admin)->post('/subscriptions', $this->payload([
            'tenantId' => 'ten-sms-fr', 'newTenant' => ['businessName' => 'Chez Ada', 'contactName' => 'Ada Lo', 'phone' => '+237600000002', 'language' => 'fr'],
        ]))->assertSessionHasNoErrors()->assertInertiaFlash('welcomeSms', ['name' => 'Ada Lo', 'phone' => '+237600000002', 'channel' => 'sms', 'sent' => true]);

        $welcome = collect($sent)->first(fn ($m) => $m[0] === '+237600000002' && str_contains($m[1], 'mot de passe'));
        $this->assertNotNull($welcome, 'The password SMS is in French');
        preg_match('/mot de passe (\S+)/', $welcome[1], $m);
        $tenant = Tenant::where('slug', 'ten-sms-fr')->firstOrFail();
        $this->assertTrue(Hash::check(rtrim($m[1], ',.'), $tenant->user->password), 'The texted password signs in');
        $this->assertNotNull($tenant->sign_in_sent_at);
    }

    public function test_a_new_tenant_with_an_email_gets_their_password_by_email_and_no_sms(): void
    {
        config(['services.payment_mail_test_to' => null]);
        \Illuminate\Support\Facades\Mail::fake();
        $sent = [];
        $this->app->instance(SmsSender::class, new class($sent) implements SmsSender
        {
            /** @param  list<array{0: string, 1: string}>  $sent */
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }
        });

        $this->actingAs($this->admin)->post('/subscriptions', $this->payload([
            'tenantId' => 'ten-mail', 'newTenant' => ['businessName' => 'Chez Ada', 'contactName' => 'Ada Lo', 'phone' => '+237600000002', 'email' => 'ada@chez.cm', 'language' => 'fr'],
        ]))->assertSessionHasNoErrors()->assertInertiaFlash('welcomeSms', ['name' => 'Ada Lo', 'phone' => 'ada@chez.cm', 'channel' => 'email', 'sent' => true]);

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\BillingEmail::class, fn ($m) => $m->hasTo('ada@chez.cm') && str_contains($m->render(), 'mot de passe'));
        $this->assertSame([], array_filter($sent, fn ($m) => $m[0] === '+237600000002'));
    }

    public function test_a_failed_password_sms_keeps_the_lease_and_tells_the_manager(): void
    {
        $this->app->instance(SmsSender::class, new class implements SmsSender
        {
            public function send(string $phone, string $message): void
            {
                throw new \RuntimeException('SMS provider down');
            }
        });

        $this->actingAs($this->admin)->post('/subscriptions', $this->payload([
            'tenantId' => 'ten-sms-ko', 'newTenant' => ['businessName' => 'No Signal', 'contactName' => 'Bo', 'phone' => '+237600000003', 'language' => 'en'],
        ]))->assertSessionHasNoErrors()->assertInertiaFlash('welcomeSms.sent', false);

        $this->assertTrue(Tenant::where('slug', 'ten-sms-ko')->firstOrFail()->leases()->exists());
    }

    public function test_an_occupied_shop_unknown_customer_and_other_zone_are_refused(): void
    {
        $this->actingAs($this->admin)->post('/subscriptions', $this->payload(['shopId' => 'shop-a01']))->assertSessionHasErrors('shopId');
        $this->actingAs($this->admin)->post('/subscriptions', $this->payload(['tenantId' => 'ten-nobody']))->assertSessionHasErrors('tenantId');

        $chantal = User::where('name', 'like', 'Chantal%')->first() ?? User::whereHas('role', fn ($q) => $q->where('name', 'Zone Manager'))->first();
        if ($chantal) {
            $other = Shop::whereNotIn('zone_id', $chantal->zones()->pluck('zones.id'))->whereDoesntHave('currentLease')->first();
            if ($other) {
                $this->actingAs($chantal)->post('/subscriptions', $this->payload(['shopId' => 'shop-'.strtolower(str_replace('-', '', $other->code))]))->assertSessionHasErrors('shopId');
            }
        }
        $this->assertSame(0, Lease::whereHas('shop', fn ($q) => $q->where('code', 'A-05'))->count());
    }
}
