<?php

namespace Tests\Feature;

use App\Models\Issue;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use Database\Seeders\DemoIssuesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IssuesPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoIssuesSeeder::class);
    }

    private function admin(): User
    {
        return User::where('email', 'admin@boutikflow.cm')->firstOrFail();
    }

    public function test_the_page_gets_the_seeded_issues_with_their_comments(): void
    {
        $this->assertGreaterThan(20, Issue::count());

        $this->actingAs($this->admin())->get('/issues')->assertInertia(fn (Assert $p) => $p
            ->component('manager/Issues')->has('dbIssues', Issue::count())->has('dbShops', 28)
            ->where('dbIssues.0.id', fn ($id) => str_starts_with($id, 'iss-'))
            ->has('dbIssues.0.comments'));

        $statuses = Issue::pluck('status')->map->value->unique();
        $this->assertCount(3, $statuses, 'open, in progress and resolved issues are seeded');
    }

    public function test_tenant_reports_are_keyed_as_tenants_and_staff_by_id(): void
    {
        $this->actingAs($this->admin())->get('/issues')->assertInertia(function (Assert $p) {
            $by = collect($p->toArray()['props']['dbIssues'])->pluck('reportedBy');
            $this->assertTrue($by->contains(fn ($v) => str_starts_with($v, 'tenant:')));
            $this->assertTrue($by->contains(fn ($v) => ctype_digit($v)));
        });
    }

    public function test_zone_staff_only_see_issues_of_their_zone(): void
    {
        $manager = User::where('email', 'paul@boutikflow.cm')->firstOrFail();
        $manager->update(['role_id' => Role::where('name', 'Accountant')->value('id')]); // zone managers have no access here, other staff are limited to their zones
        $count = Issue::whereHas('shop.zone', fn ($q) => $q->where('slug', 'akwa-gallery'))->count();

        $this->actingAs($manager)->get('/issues')->assertInertia(fn (Assert $p) => $p->has('dbIssues', $count));
    }

    public function test_an_issue_can_be_recorded_updated_commented_and_resolved(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $before = Issue::count();
        $photo = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

        $this->actingAs($admin)->post('/issues', [
            'shopId' => 'shop-a01', 'title' => '<b>Door stuck</b>', 'detail' => 'Cannot open', 'category' => 'Structural', 'severity' => 'High', 'photos' => [$photo],
        ])->assertSessionHasNoErrors();

        $issue = Issue::latest('id')->first();
        $this->assertSame($before + 1, Issue::count());
        $this->assertSame('Door stuck', $issue->title);
        $this->assertSame('Open', $issue->status->value);
        $this->assertSame($admin->id, $issue->reported_by);
        $this->assertCount(1, $issue->photos);
        Storage::disk('public')->assertExists($issue->photos[0]);

        $this->actingAs($admin)->patch("/issues/{$issue->id}", ['status' => 'In progress', 'severity' => 'Low'])->assertSessionHasNoErrors();
        $this->assertSame('In progress', $issue->fresh()->status->value);
        $this->assertSame('Low', $issue->fresh()->severity->value);

        $this->actingAs($admin)->post("/issues/{$issue->id}/comments", ['text' => 'Technician booked', 'internal' => true])->assertSessionHasNoErrors();
        $this->assertTrue($issue->comments()->first()->internal);

        $this->actingAs($admin)->patch("/issues/{$issue->id}", ['status' => 'Resolved']);
        $this->assertSame(now()->toDateString(), $issue->fresh()->resolved_at->toDateString());

        $this->actingAs($admin)->patch("/issues/{$issue->id}", ['status' => 'Open']);
        $this->assertNull($issue->fresh()->resolved_at);
    }

    public function test_invalid_input_and_other_zones_are_refused(): void
    {
        $manager = User::where('email', 'paul@boutikflow.cm')->firstOrFail();
        $manager->update(['role_id' => Role::where('name', 'Accountant')->value('id')]); // zone managers have no access here, other staff are limited to their zones
        $foreign = Issue::whereHas('shop.zone', fn ($q) => $q->where('slug', '!=', 'akwa-gallery'))->firstOrFail();
        $foreignShop = Shop::whereHas('zone', fn ($q) => $q->where('slug', '!=', 'akwa-gallery'))->firstOrFail();
        $key = 'shop-'.strtolower(str_replace('-', '', $foreignShop->code));

        $this->actingAs($manager)->patch("/issues/{$foreign->id}", ['status' => 'Resolved'])->assertForbidden();
        $this->actingAs($manager)->post("/issues/{$foreign->id}/comments", ['text' => 'hi'])->assertForbidden();
        $this->actingAs($manager)->post('/issues', ['shopId' => $key, 'title' => 'x', 'category' => 'Security', 'severity' => 'Low'])->assertForbidden(); // only administrators open issues
        $this->actingAs($this->admin())->post('/issues', ['shopId' => $key, 'title' => '', 'category' => 'Nope', 'severity' => 'Low'])->assertSessionHasErrors(['title', 'category']);
    }
}
