<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoShopsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The page lists are cached between visits. A cached copy must never outlive a change:
 * the clock is frozen here, so updated_at cannot tell the versions apart.
 */
class CatalogCacheTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-24 12:00'));
        $this->seed(DemoShopsSeeder::class);
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
    }

    public function test_a_second_visit_reuses_the_lists_instead_of_reading_them_again(): void
    {
        $this->actingAs($this->admin)->get('/shops')->assertOk();

        DB::enableQueryLog();
        $this->actingAs($this->admin)->get('/shops')->assertInertia(fn (Assert $p) => $p->has('dbShops', 28)->has('dbZones', 2));
        $reads = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $q) => str_contains($q, 'from "shops"'));

        $this->assertCount(0, $reads, 'The shops were read again although nothing changed.');
    }

    public function test_a_saved_change_shows_on_the_next_page_within_the_same_second(): void
    {
        $this->actingAs($this->admin)->get('/shops')->assertInertia(fn (Assert $p) => $p->where('dbShops.0.block', fn ($b) => $b !== 'Block Q'));

        Shop::where('code', 'A-01')->firstOrFail()->update(['block' => 'Block Q']);

        $this->actingAs($this->admin)->get('/shops')->assertInertia(fn (Assert $p) => $p->where('dbShops.0.block', 'Block Q'));
    }

    public function test_a_change_made_without_model_events_shows_after_the_form_post_that_made_it(): void
    {
        $this->actingAs($this->admin)->get('/zones')->assertInertia(fn (Assert $p) => $p->where('dbZones.0.name', fn ($n) => $n !== 'Renamed'));

        // A bulk update fires no model event and, with the clock frozen, leaves updated_at as it was.
        DB::table('zones')->where('slug', 'central-plaza')->update(['name' => 'Renamed']);
        $this->actingAs($this->admin)->post('/notifications/read-all');

        $this->actingAs($this->admin)->get('/zones')->assertInertia(fn (Assert $p) => $p->where('dbZones.0.name', 'Renamed'));
    }

    public function test_a_change_rebuilds_only_the_lists_made_from_the_changed_table(): void
    {
        $this->actingAs($this->admin)->get('/invoices')->assertOk();

        DB::table('zones')->where('slug', 'central-plaza')->update(['location' => 'Moved']);
        DB::enableQueryLog();
        $this->actingAs($this->admin)->get('/invoices')->assertInertia(fn (Assert $p) => $p->where('dbZones.0.location', 'Moved'));
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::flushQueryLog();
        // Every list names its zone, so all of them were built again.
        $this->assertTrue($queries->contains(fn (string $q) => str_contains($q, 'from "shops"')));

        // Invoice lines are only shown with their invoice: the receipts and shops stay as they were.
        DB::table('invoice_items')->update(['description' => 'Changed']);
        $this->actingAs($this->admin)->get('/invoices')->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');

        $this->assertTrue($queries->contains(fn (string $q) => str_starts_with($q, 'select * from "invoices"')));
        $this->assertFalse($queries->contains(fn (string $q) => str_starts_with($q, 'select * from "receipts"')));
        $this->assertFalse($queries->contains(fn (string $q) => str_starts_with($q, 'select * from "shops"')));
    }

    public function test_a_sign_in_does_not_rebuild_the_invoice_and_receipt_lists(): void
    {
        $this->actingAs($this->admin)->get('/invoices')->assertOk();

        $this->admin->forceFill(['last_seen_at' => now()])->saveQuietly();
        DB::enableQueryLog();
        $this->actingAs($this->admin)->get('/invoices')->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');

        $this->assertFalse($queries->contains(fn (string $q) => str_contains($q, 'from "invoices"') || str_contains($q, 'from "receipts"')));
    }

    public function test_a_status_change_of_a_shop_shows_on_the_shops_page(): void
    {
        $this->actingAs($this->admin)->get('/shops')->assertOk();
        $status = DB::table('shops')->where('code', 'A-01')->value('status') === 'overdue' ? 'paid' : 'overdue';

        // Noted apart from other shop edits (only the shop list shows the status), and the row count is unchanged.
        DB::table('shops')->where('code', 'A-01')->update(['status' => $status]);

        $this->actingAs($this->admin)->get('/shops')->assertInertia(fn (Assert $p) => $p->where('dbShops.0.status', $status));
    }

    public function test_each_zone_manager_gets_their_own_copy(): void
    {
        $this->actingAs($this->admin)->get('/shops')->assertInertia(fn (Assert $p) => $p->has('dbShops', 28));

        $manager = User::where('email', 'chantal@boutikflow.cm')->firstOrFail();
        $this->actingAs($manager)->get('/shops')->assertInertia(fn (Assert $p) => $p->has('dbZones', 1)->has('dbShops', 13));
    }
}
