<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\User;
use App\Services\BillingNotifier;
use App\Services\InvoiceGenerator;
use App\Services\Messenger;
use App\Services\Sms\SmsSender;
use Database\Seeders\DemoLeasesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * One channel per person: a tenant who gave an email gets emails only, every other tenant SMS only.
 * Administrators get SMS, never emails, unless they turned SMS alerts off.
 */
class MessageChannelTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{0: string, 1: string}> */
    private array $sms = [];

    private Invoice $invoice;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.payment_mail_test_to' => null]);
        Mail::fake();
        $this->app->instance(SmsSender::class, new class($this->sms) implements SmsSender
        {
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }
        });
        $this->seed(DemoLeasesSeeder::class);
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $this->travelTo('2026-12-24 12:00:00');
        $this->invoice = Invoice::whereColumn('amount_paid', '<', 'amount_due')->first()
            ?? app(InvoiceGenerator::class)->generateFor(Lease::active()->firstOrFail(), now())[0];
        $this->invoice->load('lease.shop', 'lease.tenant.user');
        $this->sms = [];
    }

    private function tenantUser(): User
    {
        return $this->invoice->lease->tenant->user;
    }

    private function giveEmail(?string $email): void
    {
        $this->tenantUser()->update(['email' => $email ?? 'x'.User::NO_EMAIL_DOMAIN]);
        $this->invoice->refresh()->load('lease.shop', 'lease.tenant.user');
    }

    /** @return list<string> */
    private function textsTo(User $user): array
    {
        return array_values(array_map(fn ($s) => $s[1], array_filter($this->sms, fn ($s) => $s[0] === $user->phone)));
    }

    private function emailsTo(string $address): int
    {
        return Mail::sent(Mailable::class, fn (Mailable $m) => $m->hasTo($address))->count();
    }

    public function test_a_tenant_with_an_email_gets_the_invoice_by_email_only(): void
    {
        $this->giveEmail('tenant@example.com');
        $this->assertSame(Messenger::EMAIL, Messenger::channelFor($this->tenantUser()));

        app(BillingNotifier::class)->notifyInvoice($this->invoice);

        $this->assertSame(1, $this->emailsTo('tenant@example.com'));
        $this->assertSame([], $this->textsTo($this->tenantUser()));
    }

    public function test_a_tenant_without_an_email_gets_the_invoice_by_sms_only(): void
    {
        $this->giveEmail(null);

        app(BillingNotifier::class)->notifyInvoice($this->invoice);

        $this->assertCount(1, $this->textsTo($this->tenantUser()));
        Mail::assertNothingSent();
    }

    public function test_a_payment_texts_administrators_and_never_emails_them(): void
    {
        $this->giveEmail('tenant@example.com');

        $this->actingAs($this->admin)->post("/invoices/{$this->invoice->slug}/payments", ['amount' => 1000, 'paymentMethod' => 'Cash'])->assertSessionHasNoErrors();

        $texts = $this->textsTo($this->admin);
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('payment of 1 000 FCFA received', $texts[0]);
        $this->assertSame(0, $this->emailsTo($this->admin->email));
        // The tenant: the receipt by email, no SMS.
        $this->assertSame(1, $this->emailsTo('tenant@example.com'));
        $this->assertSame([], $this->textsTo($this->tenantUser()));
    }

    public function test_every_new_invoice_texts_administrators_once(): void
    {
        app(BillingNotifier::class)->notifyInvoice($this->invoice);
        // Announced again (the tenant's message failed and is retried): the administrators are not texted twice.
        $this->invoice->update(['notified_at' => null]);
        app(BillingNotifier::class)->notifyInvoice($this->invoice->fresh());

        $texts = $this->textsTo($this->admin);
        $this->assertCount(1, $texts);
        $this->assertStringContainsString("invoice {$this->invoice->invoice_number} issued to", $texts[0]);
    }

    public function test_an_administrator_can_turn_sms_alerts_off(): void
    {
        $this->actingAs($this->admin)->patch("/configuration/users/{$this->admin->id}", [
            'name' => $this->admin->name, 'email' => $this->admin->email, 'phone' => $this->admin->phone, 'smsAlerts' => false,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($this->admin->fresh()->sms_alerts);

        $this->actingAs($this->admin)->post("/invoices/{$this->invoice->slug}/payments", ['amount' => 1000, 'paymentMethod' => 'Cash'])->assertSessionHasNoErrors();

        $this->assertSame([], $this->textsTo($this->admin));
    }

    public function test_the_sign_in_code_goes_by_email_to_a_tenant_who_gave_one(): void
    {
        $this->giveEmail('tenant@example.com');
        $this->tenantUser()->update(['password' => 'password']);

        $this->post('/login', ['phone' => $this->tenantUser()->phone, 'password' => 'password'])->assertRedirect(route('login.code'));

        $this->assertSame(1, $this->emailsTo('tenant@example.com'));
        $this->assertSame([], $this->textsTo($this->tenantUser()));
        $this->get('/login/code')->assertInertia(fn ($page) => $page->where('phone', fn ($p) => str_ends_with($p, '@example.com')));
    }
}
