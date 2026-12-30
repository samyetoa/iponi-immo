<?php

namespace Tests\Feature;

use App\Enums\ShopStatus;
use App\Mail\BillingEmail;
use App\Models\Issue;
use App\Models\Lease;
use App\Models\Role;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;
use App\Services\Sms\SmsSender;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Who is told when a shop issue is opened, reported, answered and closed. */
class IssueNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    private User $tenant;

    /** @var object{sent: list<array{string, string}>, fail: bool} */
    private object $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoUsersSeeder::class);
        Mail::fake();
        Storage::fake('public');
        config(['services.payment_mail_test_to' => null]);
        $this->sms = new class implements SmsSender
        {
            /** @var list<array{string, string}> */
            public array $sent = [];

            public bool $fail = false;

            public function send(string $phone, string $message): void
            {
                if ($this->fail) {
                    throw new \RuntimeException('gateway down');
                }
                $this->sent[] = [$phone, $message];
            }
        };
        $this->app->instance(SmsSender::class, $this->sms);

        $admins = User::whereHas('role', fn ($q) => $q->where('name', 'Administrator'))->orderBy('id')->get();
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        // One administrator on duty, so the texts can be counted.
        User::whereIn('id', $admins->pluck('id'))->whereKeyNot($this->admin->id)->update(['active' => false]);
        $this->admin->update(['phone' => '+237600000001']);

        $this->manager = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Property Manager'])->id]);
        $zone = Zone::create(['slug' => 'z', 'name' => 'Marché', 'town' => 'Douala', 'lat' => 4, 'lng' => 9, 'manager_id' => $this->manager->id]);
        // No email address: this tenant is told by SMS.
        $this->tenant = User::factory()->create(['phone' => '+237600000002', 'email' => 'ngo'.User::NO_EMAIL_DOMAIN, 'role_id' => Role::firstOrCreate(['name' => 'Tenant'])->id]);
        $record = Tenant::create([
            'slug' => 'ten-ngo', 'user_id' => $this->tenant->id, 'business_name' => 'Boutique Ngo', 'contact_name' => 'Marie Ngo', 'category' => 'Retail',
            'language' => 'en', 'joined_date' => now()->subYear(), 'avatar_initials' => 'BN', 'accent_color' => '#0071E3',
        ]);
        foreach (['X-001', 'X-002'] as $code) {
            Shop::create(['zone_id' => $zone->id, 'code' => $code, 'area_sqm' => 20, 'monthly_rent' => 20000, 'status' => ShopStatus::Available, 'amenities' => []]);
        }
        Lease::create([
            'shop_id' => Shop::where('code', 'X-001')->value('id'), 'tenant_id' => $record->id, 'activity' => 'Clothing', 'monthly_rent' => 20000,
            'billing_cycle' => 'Monthly', 'start_date' => now()->subYear(), 'end_date' => now()->addYear(), 'security_deposit' => 0, 'status' => 'Active',
        ]);
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return ['shopId' => 'shop-x001', 'title' => 'Water leak', 'detail' => 'Under the sink', 'category' => 'Plumbing', 'severity' => 'High', ...$overrides];
    }

    /** @return list<string> */
    private function bell(User $user): array
    {
        return $user->notifications()->get()->filter(fn ($n) => $n->data['kind'] === 'issue')->map(fn ($n) => $n->data['title'])->values()->all();
    }

    public function test_a_tenant_with_an_email_is_emailed_about_the_issue_instead_of_texted(): void
    {
        $this->tenant->update(['email' => 'ngo@example.com']);

        $this->actingAs($this->admin)->post('/issues', $this->form())->assertSessionHasNoErrors();

        Mail::assertSent(BillingEmail::class, fn (BillingEmail $m) => $m->hasTo('ngo@example.com') && str_contains($m->render(), 'Water leak'));
        $this->assertSame([], $this->sms->sent);
    }

    public function test_the_tenant_is_texted_when_an_issue_is_opened_and_closed_only(): void
    {
        $this->actingAs($this->admin)->post('/issues', $this->form())->assertSessionHasNoErrors();
        $issue = Issue::sole();
        $this->assertSame($this->admin->id, $issue->assigned_to, 'the administrator who opens it, not the zone manager');
        $this->assertCount(1, $this->sms->sent);
        $this->assertSame('+237600000002', $this->sms->sent[0][0]);
        $this->assertStringContainsString('Water leak', $this->sms->sent[0][1]);

        $this->patch("/issues/{$issue->id}", ['status' => 'In progress']);
        $this->patch("/issues/{$issue->id}", ['severity' => 'Low']);
        $this->assertCount(1, $this->sms->sent, 'progress and edits are not texted');

        $this->patch("/issues/{$issue->id}", ['status' => 'Resolved']);
        $this->patch("/issues/{$issue->id}", ['status' => 'Resolved']);
        $this->assertCount(2, $this->sms->sent, 'closing twice texts once');
        $this->assertStringContainsString('resolved', $this->sms->sent[1][1]);

        $this->assertCount(3, $this->bell($this->tenant));
        $this->assertSame([], $this->bell($this->manager));
    }

    public function test_a_tenant_report_opens_an_issue_and_tells_administrators_only(): void
    {
        $photo = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        $this->actingAs($this->tenant)->post('/tenant/issues', $this->form(['photos' => [$photo]]))->assertSessionHasNoErrors();

        $issue = Issue::sole();
        $this->assertSame('Open', $issue->status->value);
        $this->assertSame($this->tenant->id, $issue->reported_by);
        $this->assertSame($this->admin->id, $issue->assigned_to);
        Storage::disk('public')->assertExists($issue->photos[0]);

        // In-app only: no SMS and no email to the administrators.
        $this->assertSame([], $this->sms->sent);
        $this->assertCount(1, $this->bell($this->admin));
        $this->assertSame([], $this->bell($this->manager));
        Mail::assertNothingSent();

        $this->get('/tenant/issues')->assertInertia(fn ($p) => $p->has('dbIssues', 1));
    }

    public function test_a_tenant_reports_only_in_their_own_shop_and_a_few_times_an_hour(): void
    {
        $this->actingAs($this->tenant)->post('/tenant/issues', $this->form(['shopId' => 'shop-x002']))->assertSessionHasErrors('shopId');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/tenant/issues', $this->form())->assertSessionHasNoErrors();
        }
        $this->post('/tenant/issues', $this->form())->assertSessionHasErrors('title');
        $this->assertSame(5, Issue::count());
    }

    public function test_replies_reach_the_other_side_in_the_bell_and_internal_notes_do_not(): void
    {
        $issue = Issue::create(['shop_id' => Shop::where('code', 'X-001')->value('id'), 'title' => 'Leak', 'category' => 'Plumbing', 'severity' => 'Low', 'status' => 'Open', 'reported_by' => $this->admin->id]);

        $this->actingAs($this->admin)->post("/issues/{$issue->id}/comments", ['text' => 'secret', 'internal' => true]);
        $this->assertSame([], $this->bell($this->tenant));
        $this->post("/issues/{$issue->id}/comments", ['text' => 'We come tomorrow']);
        $this->assertCount(1, $this->bell($this->tenant));
        $this->assertSame([], $this->bell($this->admin));

        $this->actingAs($this->tenant)->post("/tenant/issues/{$issue->id}/comments", ['text' => 'Thank you']);
        $this->assertCount(1, $this->bell($this->admin));
        $this->assertCount(1, $this->bell($this->tenant));
        // Replies are in-app only: no SMS and no email either way.
        $this->assertSame([], $this->sms->sent);
        Mail::assertNothingSent();
    }

    public function test_only_administrators_open_and_close_issues(): void
    {
        $issue = Issue::create(['shop_id' => Shop::where('code', 'X-001')->value('id'), 'title' => 'Leak', 'category' => 'Plumbing', 'severity' => 'Low', 'status' => 'Open', 'reported_by' => $this->admin->id]);
        $accountant = User::factory()->create(['role_id' => Role::where('name', 'Accountant')->firstOrFail()->id]);
        $accountant->zones()->attach($issue->shop->zone_id);

        foreach ([$this->manager, $accountant, $this->tenant] as $user) {
            $this->actingAs($user)->post('/issues', $this->form())->assertForbidden();
            $this->actingAs($user)->patch("/issues/{$issue->id}", ['status' => 'Resolved'])->assertForbidden();
        }
        $this->assertSame(1, Issue::count());
        $this->assertSame('Open', $issue->fresh()->status->value);
    }

    public function test_a_failed_sms_does_not_stop_the_issue_and_an_empty_shop_texts_nobody(): void
    {
        $this->actingAs($this->admin)->post('/issues', $this->form(['shopId' => 'shop-x002']))->assertSessionHasNoErrors();
        $this->assertSame([], $this->sms->sent);

        $this->sms->fail = true;
        $this->post('/issues', $this->form())->assertSessionHasNoErrors();
        $this->assertSame(2, Issue::count());
        $this->assertCount(1, $this->bell($this->tenant));
    }
}
