<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(string $role = 'Administrator'): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->value('id'), 'active' => true]);
    }

    /** The switcher saves in the background: an instant empty answer, no redirect to rebuild the whole page. */
    public function test_the_switcher_gets_an_instant_answer_not_a_page_reload(): void
    {
        $this->actingAs($this->user())
            ->postJson('/locale', ['locale' => 'fr'])
            ->assertNoContent()
            ->assertCookie('locale', 'fr');
    }

    public function test_the_language_is_saved_on_the_account_and_used_on_every_device(): void
    {
        $user = $this->user();
        $this->actingAs($user)->postJson('/locale', ['locale' => 'fr'])->assertNoContent();
        $this->assertSame('fr', $user->fresh()->locale);

        // Another device: no cookie, a new session.
        $this->flushSession();
        $this->actingAs($user->fresh())->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'fr')->etc());
    }

    public function test_the_language_survives_signing_out_on_this_device(): void
    {
        $this->actingAs($this->user())->postJson('/locale', ['locale' => 'fr']);
        $this->post('/logout');

        // The login page, signed out, in the language last picked here.
        $this->withCookie('locale', 'fr')->get('/login')
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'fr')->etc());
    }

    public function test_switching_back_to_english_is_remembered_too(): void
    {
        $user = $this->user();
        $this->actingAs($user)->postJson('/locale', ['locale' => 'fr']);
        $this->actingAs($user)->postJson('/locale', ['locale' => 'en']);

        $this->assertSame('en', $user->fresh()->locale);
        $this->flushSession();
        $this->actingAs($user->fresh())->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'en')->etc());
    }

    public function test_the_account_language_wins_over_the_last_one_picked_on_a_shared_device(): void
    {
        $user = $this->user();
        $user->forceFill(['locale' => 'en'])->save();

        $this->withCookie('locale', 'fr')->actingAs($user)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'en')->etc());
    }

    public function test_a_tenant_who_never_picked_one_gets_their_notification_language(): void
    {
        $user = $this->user('Tenant');
        Tenant::create(['user_id' => $user->id, 'business_name' => 'B', 'contact_name' => 'C', 'joined_date' => '2026-01-01', 'language' => 'fr']);

        $this->actingAs($user->fresh())->get('/tenant')
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'fr')->etc());
    }

    public function test_an_unknown_language_is_refused(): void
    {
        $user = $this->user();
        $this->actingAs($user)->postJson('/locale', ['locale' => 'de'])->assertUnprocessable();
        $this->assertNull($user->fresh()->locale);
    }

    public function test_without_javascript_the_form_still_goes_back_to_the_page(): void
    {
        $this->actingAs($this->user())->from('/dashboard')->post('/locale', ['locale' => 'fr'])->assertRedirect('/dashboard');
    }
}
