<?php

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Enums\ShopStatus;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Role;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;
use App\Models\Reminder;
use App\Services\InvoiceGenerator;
use App\Services\Sms\SmsSender;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InvoiceSchedulerTest extends TestCase
{
    use RefreshDatabase;

    private function lease(string $start, BillingCycle $cycle = BillingCycle::Monthly, string $end = '2030-12-31', string $code = 'A-01'): Lease
    {
        $zone = Zone::firstOrCreate(['slug' => 'z'], ['name' => 'Zone', 'town' => 'Douala', 'lat' => 4, 'lng' => 9]);
        $shop = Shop::create(['zone_id' => $zone->id, 'code' => $code, 'area_sqm' => 40, 'monthly_rent' => 100000, 'status' => ShopStatus::Paid, 'amenities' => []]);
        // No email address: this tenant is told by SMS.
        $user = User::factory()->create(['email' => 'shop-'.$code.User::NO_EMAIL_DOMAIN, 'role_id' => Role::firstOrCreate(['name' => 'Tenant'])->id]);
        $tenant = Tenant::create(['user_id' => $user->id, 'business_name' => 'Shop '.$code, 'contact_name' => 'Owner', 'joined_date' => $start]);

        return Lease::create([
            'shop_id' => $shop->id, 'tenant_id' => $tenant->id, 'monthly_rent' => 100000, 'billing_cycle' => $cycle,
            'start_date' => $start, 'end_date' => $end, 'security_deposit' => 200000, 'status' => LeaseStatus::Active,
        ]);
    }

    /** Replace the SMS gateway with one that keeps what was sent: [phone, message] pairs. */
    private function fakeSms(bool $fails = false): object
    {
        $fake = new class implements SmsSender
        {
            public array $sent = [];

            public bool $fails = false;

            public function send(string $phone, string $message): void
            {
                if ($this->fails) {
                    throw new \RuntimeException('gateway down');
                }
                $this->sent[] = [$phone, $message];
            }
        };
        $fake->fails = $fails;
        $this->app->instance(SmsSender::class, $fake);

        return $fake;
    }

    private function run_on(string $date): void
    {
        $this->artisan('billing:generate-invoices', ['--date' => $date])->assertSuccessful();
    }

    public function test_the_command_is_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains($e->command, 'billing:generate-invoices'));

        $this->assertCount(1, $events);
        $this->assertSame('10 0 * * *', $events->first()->expression);
    }

    public function test_an_invoice_is_issued_on_the_billing_day_and_never_twice(): void
    {
        $lease = $this->lease('2026-03-15');

        $this->run_on('2026-03-14');
        $this->assertSame(0, $lease->invoices()->count()); // not started yet

        $this->run_on('2026-03-15');
        $first = $lease->invoices()->firstOrFail();
        $this->assertSame(['March 2026 Rent', '2026-03-01', '2026-03-31', '2026-03-20', 100000], [
            $first->period_label, $first->period_start->toDateString(), $first->period_end->toDateString(), $first->due_date->toDateString(), $first->amount_due,
        ]);
        $this->assertSame(InvoiceStatus::DueSoon, $first->status);

        $this->run_on('2026-03-15');
        $this->run_on('2026-04-14');
        $this->assertSame(1, $lease->invoices()->count()); // April is billed on the 15th

        $this->run_on('2026-04-15');
        $this->assertSame(2, $lease->invoices()->count());
        $this->assertSame('April 2026 Rent', $lease->invoices()->latest('id')->first()->period_label);
    }

    public function test_a_quarterly_lease_is_billed_every_three_months(): void
    {
        $lease = $this->lease('2026-01-10', BillingCycle::Quarterly);

        $this->run_on('2026-12-12');

        $this->assertSame(['Jan – Mar 2026 Rent', 'Apr – Jun 2026 Rent', 'Jul – Sep 2026 Rent', 'Oct – Dec 2026 Rent'], $lease->invoices()->orderBy('period_start')->pluck('period_label')->all());
        $this->assertSame(300000, $lease->invoices()->first()->amount_due);
    }

    public function test_a_late_run_catches_up_on_every_missed_invoice_in_order(): void
    {
        $lease = $this->lease('2026-01-05');

        $this->run_on('2026-05-20');

        $invoices = $lease->invoices()->orderBy('id')->get();
        $this->assertCount(5, $invoices);
        $this->assertSame(['2026-01-01', '2026-02-01', '2026-03-01', '2026-04-01', '2026-05-01'], $invoices->map(fn ($i) => $i->period_start->toDateString())->all());
        $this->assertSame(5, $invoices->pluck('invoice_number')->unique()->count());
        // January to April are long past due, May was issued on the 5th and is due on the 10th.
        $this->assertSame(array_fill(0, 5, InvoiceStatus::Overdue), $invoices->map->status->all());
    }

    public function test_the_months_paid_upfront_delay_the_next_invoice(): void
    {
        $lease = $this->lease('2026-12-01');
        // What renting a shop with 3 months upfront creates (see LeaseController).
        Invoice::create([
            'slug' => 'inv-2026-1', 'invoice_number' => 'INV-2026-1', 'lease_id' => $lease->id, 'period_start' => '2026-12-01',
            'period_end' => '2027-02-28', 'period_label' => 'Dec 2026 – Feb 2027 Rent (Upfront)', 'due_date' => '2026-12-06',
            'amount_due' => 300000, 'amount_paid' => 300000, 'status' => InvoiceStatus::Paid,
        ]);

        $this->run_on('2027-02-28');
        $this->assertSame(1, $lease->invoices()->count());

        $this->run_on('2027-03-01');
        $this->assertSame('March 2027 Rent', $lease->invoices()->latest('id')->first()->period_label);
    }

    public function test_no_invoice_after_the_lease_ends_or_for_an_ended_lease(): void
    {
        $short = $this->lease('2026-10-01', end: '2026-11-30');
        $ended = $this->lease('2026-10-01', code: 'A-02');
        $ended->update(['status' => LeaseStatus::Ended]);

        $this->run_on('2027-06-01');

        $this->assertSame(['October 2026 Rent', 'November 2026 Rent'], $short->invoices()->orderBy('id')->pluck('period_label')->all());
        $this->assertSame(0, $ended->invoices()->count());
    }

    public function test_statuses_follow_the_calendar_and_the_shop_status_follows_its_invoices(): void
    {
        $lease = $this->lease('2026-12-01');
        $this->run_on('2026-12-01');
        $invoice = $lease->invoices()->firstOrFail(); // due 2026-12-06

        $this->assertSame(ShopStatus::DueSoon, $lease->shop->fresh()->status);

        $invoice->update(['amount_paid' => 40000]);
        app(InvoiceGenerator::class)->refreshStatuses(Carbon::parse('2026-12-05'));
        $this->assertSame(InvoiceStatus::Partial, $invoice->fresh()->status);

        $this->run_on('2026-12-06');
        $this->assertSame(InvoiceStatus::Overdue, $invoice->fresh()->status);
        $this->assertSame(ShopStatus::Overdue, $lease->shop->fresh()->status);

        $invoice->update(['amount_paid' => 100000]);
        $this->run_on('2026-12-07');
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertSame(ShopStatus::Paid, $lease->shop->fresh()->status);
    }

    public function test_automatic_invoices_are_written_to_the_activity_log(): void
    {
        $this->lease('2026-12-01');

        $this->run_on('2026-12-01');

        $log = \App\Models\ActivityLog::where('action', 'invoice.created')->firstOrFail();
        $this->assertNull($log->user_id);
        $this->assertTrue($log->properties['automatic']);
    }

    public function test_the_tenant_gets_an_sms_when_an_invoice_is_generated(): void
    {
        $sms = $this->fakeSms();
        $lease = $this->lease('2026-12-01');
        $lease->tenant->user->update(['phone' => '+237600000111']);

        $this->run_on('2026-12-01');
        $this->run_on('2026-12-01'); // a second run must not text again

        $this->assertCount(1, $sms->sent);
        [$phone, $message] = $sms->sent[0];
        $this->assertSame('+237600000111', $phone);
        $this->assertStringContainsString('100 000 FCFA', $message);
        $this->assertStringContainsString('A-01', $message);
        $this->assertStringContainsString('06/12/2026', $message);
        $this->assertStringNotContainsString('Total unpaid', $message);
        $this->assertSame('2026-12-01', $lease->invoices()->first()->notified_at->toDateString());
    }

    public function test_a_tenant_with_an_email_gets_the_invoice_and_each_reminder_by_email_and_no_sms(): void
    {
        config(['services.payment_mail_test_to' => null]);
        \Illuminate\Support\Facades\Mail::fake();
        $sms = $this->fakeSms();
        $lease = $this->lease('2026-01-01');
        $lease->tenant->user->update(['phone' => '+237600000111', 'email' => 'shop@example.com']);

        $this->run_on('2026-01-01');
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\BillingEmail::class, fn ($m) => str_contains($m->envelope()->subject, 'invoice') && $m->hasTo($lease->tenant->user->email));

        $this->run_on('2026-01-15');
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\BillingEmail::class, 2);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\BillingEmail::class, fn ($m) => str_contains($m->envelope()->subject, 'overdue'));
        $this->assertSame([], $sms->sent);
        $this->assertSame('Email', \App\Models\Reminder::latest('id')->first()->channel->value);
    }

    public function test_a_failed_sms_is_retried_by_the_next_run(): void
    {
        $sms = $this->fakeSms(fails: true);
        $lease = $this->lease('2026-12-01');
        $lease->tenant->user->update(['phone' => '+237600000111']);

        $this->run_on('2026-12-01');
        $this->assertNull($lease->invoices()->first()->notified_at);

        $sms->fails = false;
        $this->run_on('2026-12-02');
        $this->assertCount(1, $sms->sent);
        $this->assertSame('2026-12-02', $lease->invoices()->first()->notified_at->toDateString());
    }

    public function test_reminders_go_out_every_14_days_after_the_invoice_sms_until_the_next_invoice(): void
    {
        $sms = $this->fakeSms();
        $lease = $this->lease('2026-01-01');
        $lease->tenant->user->update(['phone' => '+237600000111']);

        $this->run_on('2026-01-01'); // invoice SMS
        $this->run_on('2026-01-14'); // 13 days later: too early
        $this->assertCount(1, $sms->sent);

        $this->run_on('2026-01-15'); // 14 days after the invoice SMS
        $this->assertCount(2, $sms->sent);
        $this->assertSame(1, Reminder::count());
        $reminder = Reminder::firstOrFail();
        $this->assertSame(['SMS', 100000, '2026-01-15', null], [$reminder->channel->value, $reminder->amount, $reminder->sent_at->toDateString(), $reminder->sent_by]);

        $this->run_on('2026-01-16'); // once is enough: nothing the day after
        $this->assertCount(2, $sms->sent);

        $this->run_on('2026-01-29'); // 14 days after the first reminder
        $this->assertCount(3, $sms->sent);

        $this->run_on('2026-02-01'); // the next invoice: its SMS restarts the count
        $this->assertCount(4, $sms->sent);
        $this->assertStringContainsString('Total unpaid: 200 000 FCFA (2 invoices)', $sms->sent[3][1]);

        $this->run_on('2026-02-14');
        $this->assertCount(4, $sms->sent);
        $this->run_on('2026-02-15');
        $this->assertCount(5, $sms->sent);
    }

    public function test_many_unpaid_invoices_make_one_sms_with_the_sum_of_the_debts_across_subscriptions(): void
    {
        $sms = $this->fakeSms();
        $first = $this->lease('2026-01-01');
        $first->tenant->user->update(['phone' => '+237600000111']);
        // A second shop for the same tenant.
        $shop = Shop::create(['zone_id' => $first->shop->zone_id, 'code' => 'A-02', 'area_sqm' => 30, 'monthly_rent' => 50000, 'status' => ShopStatus::Paid, 'amenities' => []]);
        Lease::create([
            'shop_id' => $shop->id, 'tenant_id' => $first->tenant_id, 'monthly_rent' => 50000, 'billing_cycle' => BillingCycle::Monthly,
            'start_date' => '2026-01-01', 'end_date' => '2030-12-31', 'security_deposit' => 0, 'status' => LeaseStatus::Active,
        ]);

        $this->run_on('2026-03-01'); // January, February and March of both shops are issued at once
        $sms->sent = [];

        $this->run_on('2026-03-15');

        $this->assertCount(1, $sms->sent); // one SMS for the tenant, not one per invoice
        $this->assertStringContainsString('450 000 FCFA', $sms->sent[0][1]); // 3 x 100 000 + 3 x 50 000
        $this->assertStringContainsString('6 invoice(s)', $sms->sent[0][1]);
        $this->assertStringContainsString('A-01, A-02', $sms->sent[0][1]);
        $this->assertSame(450000, Reminder::firstOrFail()->amount);
    }

    public function test_nothing_is_sent_once_the_tenant_has_paid(): void
    {
        $sms = $this->fakeSms();
        $lease = $this->lease('2026-01-01');
        $lease->tenant->user->update(['phone' => '+237600000111']);

        $this->run_on('2026-01-01');
        $lease->invoices()->update(['amount_paid' => 100000]);

        $this->run_on('2026-01-20');

        $this->assertCount(1, $sms->sent);
        $this->assertSame(0, Reminder::count());
    }
}
