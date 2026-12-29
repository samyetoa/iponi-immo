<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SessionExpiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_expired_page_sends_the_user_to_the_login_page(): void
    {
        Route::middleware('web')->post('/_expired', fn () => throw new TokenMismatchException);

        $this->post('/_expired', [], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertRedirect(route('login'));
    }

    public function test_the_session_lifetime_is_shared_only_with_signed_in_users(): void
    {
        $this->get(route('login'))->assertInertia(fn ($page) => $page->where('sessionLifetime', null));

        $this->actingAs(User::factory()->create())
            ->get(route('profile.edit'))
            ->assertInertia(fn ($page) => $page->where('sessionLifetime', (int) config('session.lifetime')));
    }
}
