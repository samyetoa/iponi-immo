<?php

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\LeaseStatus;
use App\Enums\ShopStatus;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Reminder;
use App\Models\Role;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;
use App\Services\Sms\SmsSender;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReminderSendTest extends TestCase
{
    use RefreshDatabase;

    private function unpaidInvoice(string $language = 'en'): Invoice
    {
        $zone = Zone::firstOrCreate(['slug' => 'z'], ['name' => 'Zone', 'town' => 'Douala', 'lat' => 4, 'lng' => 9]);
        $shop = Shop::create(['zone_id' => $zone->id, 'code' => 'R-01', 'area_sqm' => 40, 'monthly_rent' => 100000, 'status' => ShopStatus::Paid, 'amenities' => []]);
        // No email address: this tenant is told by SMS.
        $user = User::factory()->create(['phone' => '+237600000555', 'email' => 'late'.User::NO_EMAIL_DOMAIN, 'role_id' => Role::firstOrCreate(['name' => 'Tenant'])->id]);
        $tenant = Tenant::create(['user_id' => $user->id, 'business_name' => 'Late Shop', 'contact_name' => 'Owner', 'joined_date' => '2026-10-01', 'language' => $language]);
        Lease::create([
            'shop_id' => $shop->id, 'tenant_id' => $tenant->id, 'monthly_rent' => 100000, 'billing_cycle' => BillingCycle::Monthly,
            'start_date' => '2026-10-05', 'end_date' => '2030-12-31', 'security_deposit' => 200000, 'status' => LeaseStatus::Active,
        ]);
        $this->artisan('billing:generate-invoices', ['--date' => '2026-11-20'])->assertSuccessful();

        return Invoice::orderBy('id')->firstOrFail();
    }

    private function fakeSms(): object
    {
        $fake = new class implements SmsSender
        {
            /** @var list<array{string, string}> */
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }
        };
        $this->app->instance(SmsSender::class, $fake);

        return $fake;
    }

    public function test_a_reminder_sent_from_the_page_texts_the_tenant_and_is_recorded(): void
    {
        $this->seed(DemoUsersSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $invoice = $this->unpaidInvoice();
        $sms = $this->fakeSms();

        $this->actingAs($admin)->post('/reminders', [
            'invoices' => [$invoice->slug ?? 'inv-'.$invoice->id], 'channels' => ['SMS'], 'level' => 'Firm',
        ])->assertSessionHasNoErrors();

        $this->assertCount(1, $sms->sent);
        $this->assertSame('+237600000555', $sms->sent[0][0]);
        $this->assertStringContainsString($invoice->invoice_number, $sms->sent[0][1]);
        $reminder = Reminder::latest('id')->firstOrFail();
        $this->assertSame('SMS', $reminder->channel->value);
        $this->assertSame('Firm', $reminder->level->value);
        $this->assertSame($admin->id, $reminder->sent_by);
    }

    public function test_a_french_tenant_gets_the_reminder_in_french_and_whatsapp_alone_sends_nothing(): void
    {
        $this->seed(DemoUsersSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $invoice = $this->unpaidInvoice('fr');
        $ref = $invoice->slug ?? 'inv-'.$invoice->id;
        $sms = $this->fakeSms();
        $before = Reminder::count();

        $this->actingAs($admin)->post('/reminders', ['invoices' => [$ref], 'channels' => ['WhatsApp'], 'level' => 'auto'])->assertSessionHasNoErrors();
        $this->assertCount(0, $sms->sent);
        $this->assertSame($before, Reminder::count());

        $this->actingAs($admin)->post('/reminders', ['invoices' => [$ref], 'channels' => ['SMS'], 'level' => 'auto', 'levels' => [$ref => 'Friendly']])->assertSessionHasNoErrors();
        $this->assertCount(1, $sms->sent);
        $this->assertStringContainsString('rappel de Iponi Immo', $sms->sent[0][1]);
    }
}
