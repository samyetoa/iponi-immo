<?php

namespace Tests\Feature;

use App\Enums\LeaseStatus;
use App\Models\Issue;
use App\Models\Receipt;
use App\Models\Tenant;
use Database\Seeders\DemoIssuesSeeder;
use Database\Seeders\DemoPaymentsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantPortalTest extends TestCase
{
    use RefreshDatabase;

    /** The tenant with the most shops and issues, so the checks are meaningful. */
    private function tenant(): Tenant
    {
        return Tenant::whereHas('leases', fn ($q) => $q->where('status', LeaseStatus::Active))->with('user')->get()
            ->sortByDesc(fn (Tenant $t) => Issue::whereIn('shop_id', $t->leases()->select('shop_id'))->count())->first();
    }

    public function test_every_portal_page_gets_only_my_own_data(): void
    {
        $this->seed(DemoIssuesSeeder::class);
        $tenant = $this->tenant();
        $mine = $tenant->leases()->where('status', LeaseStatus::Active)->count();

        foreach (['/tenant', '/tenant/shops', '/tenant/invoices', '/tenant/receipts', '/tenant/issues', '/tenant/profile', '/tenant/subscriptions'] as $url) {
            $this->actingAs($tenant->user)->get($url)->assertInertia(fn (Assert $p) => $p
                ->where('role', 'tenant')->where('activeTenantId', $tenant->slug ?? (string) $tenant->id)
                ->has('dbTenants', 1)->has('dbLeases', $mine)
                ->has('dbShops', $tenant->leases()->distinct('shop_id')->count('shop_id'))
                ->where('dbShops.0.leases', fn ($h) => collect($h)->every(fn ($l) => $l['tenantId'] === (string) $tenant->id))
                ->where('dbInvoices', fn ($i) => collect($i)->every(fn ($x) => $x['tenantId'] === ($tenant->slug ?? (string) $tenant->id)))
                ->where('dbCollectors', fn ($c) => collect($c)->every(fn ($u) => $u['email'] === '' && $u['phone'] === '')));
        }
    }

    public function test_issues_hide_internal_notes_and_other_shops(): void
    {
        $this->seed(DemoIssuesSeeder::class);
        $tenant = $this->tenant();
        $shops = $tenant->leases()->pluck('shop_id');

        $this->actingAs($tenant->user)->get('/tenant/issues')->assertInertia(function (Assert $p) use ($shops) {
            $issues = collect($p->toArray()['props']['dbIssues']);
            $this->assertNotEmpty($issues);
            $this->assertLessThanOrEqual(Issue::whereIn('shop_id', $shops)->count(), $issues->count());
            $this->assertTrue($issues->every(fn ($i) => collect($i['comments'])->every(fn ($c) => $c['internal'] === false)));
        });
    }

    public function test_a_tenant_can_comment_on_their_own_issue_but_not_others(): void
    {
        $this->seed(DemoIssuesSeeder::class);
        $tenant = $this->tenant();
        $own = Issue::whereIn('shop_id', $tenant->leases()->select('shop_id'))->firstOrFail();
        $other = Issue::whereNotIn('shop_id', $tenant->leases()->select('shop_id'))->firstOrFail();

        $this->actingAs($tenant->user)->post("/tenant/issues/{$own->id}/comments", ['text' => '<b>Still leaking</b>'])->assertSessionHasNoErrors();
        $comment = $own->comments()->latest('id')->first();
        $this->assertSame('Still leaking', $comment->text);
        $this->assertFalse($comment->internal);
        $this->assertSame($tenant->user->id, $comment->user_id);

        $this->actingAs($tenant->user)->post("/tenant/issues/{$other->id}/comments", ['text' => 'hi'])->assertForbidden();
        $this->actingAs($tenant->user)->post("/tenant/issues/{$own->id}/comments", ['text' => ''])->assertSessionHasErrors('text');

        // Tenants cannot create or change issues.
        $this->actingAs($tenant->user)->post('/issues', [])->assertForbidden();
        $this->actingAs($tenant->user)->patch("/issues/{$own->id}", ['status' => 'Resolved'])->assertForbidden();
        $this->assertNotSame('Resolved', $own->fresh()->status->value);
    }

    public function test_a_tenant_can_update_contact_details_and_password(): void
    {
        $this->seed(DemoIssuesSeeder::class);
        $tenant = $this->tenant();
        $user = $tenant->user;
        $user->update(['password' => 'Old#Password1']);

        $this->actingAs($user)->patch('/tenant/profile', ['contactName' => 'New Contact', 'email' => 'new.contact@example.com', 'phone' => '+237 651 23 45 67'])->assertSessionHasNoErrors();
        $this->assertSame('New Contact', $tenant->fresh()->contact_name);
        $this->assertSame('new.contact@example.com', $user->fresh()->email);
        $this->assertSame('+237651234567', $user->fresh()->phone);

        $this->actingAs($user)->patch('/tenant/profile', ['contactName' => '', 'email' => 'nope', 'phone' => '1'])->assertSessionHasErrors(['contactName', 'email', 'phone']);

        $this->actingAs($user)->put('/tenant/profile/password', ['current_password' => 'wrong', 'password' => 'Brand#New2026x', 'password_confirmation' => 'Brand#New2026x'])->assertSessionHasErrors('current_password');
        $this->actingAs($user)->put('/tenant/profile/password', ['current_password' => 'Old#Password1', 'password' => 'Brand#New2026x', 'password_confirmation' => 'Brand#New2026x'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Brand#New2026x', $user->fresh()->password));
    }

    public function test_receipts_download_as_pdf_and_only_my_own(): void
    {
        $this->seed(DemoPaymentsSeeder::class);
        $tenant = Tenant::whereHas('payments')->with('user')->firstOrFail();
        $mine = Receipt::whereHas('invoice.lease', fn ($q) => $q->where('tenant_id', $tenant->id))->get();
        $theirs = Receipt::whereHas('invoice.lease', fn ($q) => $q->where('tenant_id', '!=', $tenant->id))->firstOrFail();

        $one = $this->actingAs($tenant->user)->get("/tenant/receipts/rec-{$mine->first()->id}/pdf");
        $one->assertOk()->assertHeader('content-type', 'application/pdf');
        $body = $one->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $body);
        $this->assertStringContainsString($mine->first()->receipt_number, $body);
        $this->assertStringEndsWith('%%EOF', $body);

        // The export holds every one of my receipts and none of anyone else's (a receipt can run over two pages).
        $all = $this->actingAs($tenant->user)->get('/tenant/receipts/export/pdf')->assertOk()->getContent();
        foreach ($mine as $receipt) {
            $this->assertStringContainsString($receipt->receipt_number, $all);
        }
        $this->assertStringNotContainsString($theirs->receipt_number, $all);

        $this->actingAs($tenant->user)->get("/tenant/receipts/{$theirs->id}/pdf")->assertNotFound();
        $this->actingAs($tenant->user)->get('/tenant/receipts')->assertInertia(fn (Assert $p) => $p->has('dbReceipts', $mine->count()));
    }
}
