<?php

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\LeaseStatus;
use App\Enums\ShopStatus;
use App\Mail\BillingEmail;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Reminder;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;
use App\Services\Sms\SmsSender;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Buttons that used to show a message and do nothing: statements, sessions, automatic reminders and invoicing. */
class RealButtonsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private object $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoUsersSeeder::class);
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        config(['services.payment_mail_test_to' => null]);
        $this->sms = new class implements SmsSender
        {
            /** @var list<string> */
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = $message;
            }
        };
        $this->app->instance(SmsSender::class, $this->sms);
    }

    private function tenant(string $language = 'en', ?string $email = null): Tenant
    {
        $zone = Zone::firstOrCreate(['slug' => 'z'], ['name' => 'Zone', 'town' => 'Douala', 'lat' => 4, 'lng' => 9]);
        $shop = Shop::create(['zone_id' => $zone->id, 'code' => 'R-01', 'area_sqm' => 40, 'monthly_rent' => 100000, 'status' => ShopStatus::Paid, 'amenities' => []]);
        $user = User::factory()->create(['phone' => '+237600000555', 'email' => $email ?? 'late'.User::NO_EMAIL_DOMAIN, 'role_id' => Role::firstOrCreate(['name' => 'Tenant'])->id]);
        $tenant = Tenant::create(['user_id' => $user->id, 'slug' => 'ten-owner', 'business_name' => '', 'contact_name' => 'Owner', 'joined_date' => '2026-10-01', 'language' => $language]);
        Lease::create([
            'shop_id' => $shop->id, 'tenant_id' => $tenant->id, 'monthly_rent' => 100000, 'billing_cycle' => BillingCycle::Monthly,
            'start_date' => '2026-10-05', 'end_date' => '2030-12-31', 'security_deposit' => 200000, 'status' => LeaseStatus::Active,
        ]);

        return $tenant;
    }

    private function run_billing(string $date): void
    {
        $this->artisan('billing:generate-invoices', ['--date' => $date])->assertSuccessful();
    }

    /** @param  array<string, mixed>  $changes */
    private function saveReminders(array $changes = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->admin)->patch('/configuration/automation', [
            'section' => 'reminders', 'auto' => true, 'friendlyAfter' => 1, 'firmAfter' => 7, 'finalAfter' => 15, 'templates' => [], ...$changes,
        ]);
    }

    public function test_a_statement_is_texted_to_a_tenant_without_an_email_in_their_language(): void
    {
        $this->tenant('fr');
        $this->run_billing('2026-11-20');
        $this->sms->sent = [];

        $this->actingAs($this->admin)->post('/tenants/ten-owner/statement')->assertRedirect();

        $this->assertCount(1, $this->sms->sent);
        $this->assertStringContainsString('200 000 FCFA', $this->sms->sent[0]);
        $this->assertStringContainsString('reste à payer', $this->sms->sent[0]);
    }

    public function test_a_statement_is_emailed_to_a_tenant_with_an_email(): void
    {
        $this->tenant('en', 'owner@shop.cm');
        $this->run_billing('2026-11-20');
        $this->sms->sent = [];
        Mail::fake();

        $this->actingAs($this->admin)->post('/tenants/ten-owner/statement')->assertRedirect();

        Mail::assertSent(BillingEmail::class, fn (BillingEmail $m) => str_contains($m->data['text'], '200 000 FCFA') && $m->hasTo('owner@shop.cm'));
        $this->assertCount(0, $this->sms->sent);
    }

    public function test_only_staff_who_record_payments_can_send_a_statement(): void
    {
        $this->tenant();
        $viewer = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Viewer'])->id]);

        $this->actingAs($viewer)->post('/tenants/ten-owner/statement')->assertForbidden();
        $this->assertCount(0, $this->sms->sent);
    }

    public function test_revoking_sessions_signs_the_user_out_everywhere(): void
    {
        $user = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Property Manager'])->id, 'remember_token' => 'old']);
        $this->actingAs($this->admin)->post("/configuration/users/{$user->id}/revoke-sessions")->assertRedirect();
        $this->assertNotSame('old', $user->fresh()->remember_token);

        // A session opened before.
        $this->actingAs($user->fresh())->withSession(['session_version' => 0])->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();

        // A session opened after.
        $this->actingAs($user->fresh())->withSession(['session_version' => 1])->get('/dashboard')->assertOk();
    }

    public function test_a_new_sign_in_after_a_revoke_works(): void
    {
        $user = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Property Manager'])->id]);
        $user->forceFill(['session_version' => 3])->save();
        $this->get('/login');
        auth()->login($user);

        $this->get('/dashboard')->assertOk();
    }

    public function test_only_user_managers_can_revoke_and_not_an_administrators_sessions(): void
    {
        $viewer = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Viewer'])->id]);

        $this->actingAs($viewer)->post("/configuration/users/{$this->admin->id}/revoke-sessions")->assertForbidden();
        $this->actingAs($this->admin)->post("/configuration/users/{$this->admin->id}/revoke-sessions")->assertForbidden();
    }

    public function test_automatic_reminders_can_be_switched_off_and_on(): void
    {
        $this->tenant();
        $this->run_billing('2026-10-05');
        $this->saveReminders(['auto' => false])->assertSessionHasNoErrors();
        $this->run_billing('2026-10-25');
        $this->assertSame(0, Reminder::count());

        $this->saveReminders()->assertSessionHasNoErrors();
        $this->run_billing('2026-10-26');
        $this->assertSame(1, Reminder::count());
    }

    public function test_saved_day_limits_templates_and_repeat_days_are_used(): void
    {
        $this->tenant();
        $this->run_billing('2026-10-05');
        $this->saveReminders(['finalAfter' => 60, 'firmAfter' => 5, 'templates' => ['Firm' => 'Pay {amount} for {shop}, {tenant}. {days} days.']])->assertSessionHasNoErrors();
        Setting::put('notifications', ['emailReminders' => true, 'remindEveryDays' => 20]);

        $this->run_billing('2026-10-24');
        $this->assertSame(0, Reminder::count());

        $this->run_billing('2026-10-25');
        $reminder = Reminder::sole();
        $this->assertSame('Firm', $reminder->level->value);
        $this->assertSame('Pay 100 000 FCFA for R-01, Owner. 15 days.', $reminder->message);
    }

    public function test_the_managers_own_text_reaches_a_tenant_reminded_by_email(): void
    {
        $this->tenant('en', 'owner@shop.cm');
        $this->run_billing('2026-11-20');
        Mail::fake();

        $this->actingAs($this->admin)->post('/reminders', [
            'invoices' => [Invoice::orderBy('id')->first()->slug], 'channels' => ['Email'], 'level' => 'Firm', 'message' => 'Call me today.',
        ])->assertSessionHasNoErrors();

        Mail::assertSent(BillingEmail::class, fn (BillingEmail $m) => ($m->data['text'] ?? null) === 'Call me today.');
    }

    public function test_automatic_invoicing_can_be_switched_off_and_its_due_days_are_used(): void
    {
        $this->tenant();
        $save = fn (bool $auto) => $this->actingAs($this->admin)->patch('/configuration/automation', ['section' => 'billing', 'auto' => $auto, 'dueInDays' => 12])->assertSessionHasNoErrors();

        $save(false);
        $this->run_billing('2026-10-05');
        $this->assertSame(0, Invoice::count());

        $save(true);
        $this->run_billing('2026-10-05');
        $this->assertSame('2026-10-17', Invoice::sole()->due_date->toDateString());

        $this->actingAs($this->admin)->get('/dashboard')->assertInertia(fn ($p) => $p->where('automation.billing', ['auto' => true, 'dueInDays' => 12]));
    }

    public function test_only_administrators_change_the_automation_and_the_day_limits_must_increase(): void
    {
        $manager = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Property Manager'])->id]);

        $this->saveReminders([], $manager)->assertForbidden();
        $this->saveReminders(['firmAfter' => 20])->assertSessionHasErrors('finalAfter');
    }
}
