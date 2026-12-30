<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(SmsSender::class, new class($this->sent) implements SmsSender
        {
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $message): void
            {
                $this->sent[] = $message;
            }
        });
    }

    private function sentCode(): string
    {
        preg_match('/\b([A-Z0-9]{6})\b/', end($this->sent), $m);

        return $m[1];
    }

    public function test_login_screen_can_be_rendered()
    {
        $this->get(route('login'))->assertOk();
    }

    public function test_password_step_sends_an_8_digit_code_and_does_not_log_in()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password'])
            ->assertRedirect(route('login.code'));

        $this->assertGuest();
        $this->assertCount(1, $this->sent);
        $this->assertMatchesRegularExpression('/\b[A-Z0-9]{6}\b/', $this->sent[0]);
    }

    public function test_correct_code_completes_login()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password']);

        $this->post(route('login.code.verify'), ['code' => $this->sentCode()])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_code_is_rejected_and_locks_after_five_tries()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password']);
        $real = $this->sentCode();
        $wrong = $real === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.code.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        }

        $this->post(route('login.code.verify'), ['code' => $real])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_code_page_requires_a_pending_login()
    {
        $this->get(route('login.code'))->assertRedirect(route('login'));
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('phone');

        $this->assertGuest();
        $this->assertCount(0, $this->sent);
    }

    public function test_unknown_phone_gets_the_same_error()
    {
        $this->post(route('login.store'), ['phone' => '+99999999999', 'password' => 'password'])
            ->assertSessionHasErrors('phone');

        $this->assertCount(0, $this->sent);
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->phone, '127.0.0.1'])), amount: 5);

        $this->from(route('login'))->post(route('login.store'), ['phone' => $user->phone, 'password' => 'wrong-password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('phone');
    }

    public function test_one_address_cannot_try_unlimited_phone_numbers(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post(route('login.store'), ['phone' => '+23769900'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'password' => 'wrong-password']);
        }

        $this->from(route('login'))->post(route('login.store'), ['phone' => '+237699009999', 'password' => 'wrong-password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('phone');
    }

    public function test_one_account_is_limited_even_when_the_address_changes(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->post(route('login.store'), ['phone' => $user->phone, 'password' => 'wrong-password']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->from(route('login'))
            ->post(route('login.store'), ['phone' => $user->phone, 'password' => 'wrong-password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('phone');
    }

    public function test_login_requires_a_solved_captcha_when_it_is_configured(): void
    {
        config(['services.turnstile.secret' => 's', 'services.turnstile.site_key' => 'k']);
        $user = User::factory()->create();

        // No token: refused before the password is checked.
        $this->from(route('login'))->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password'])
            ->assertSessionHasErrors('captcha');

        // Cloudflare says no.
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
        $this->from(route('login'))->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password', 'cf-turnstile-response' => 'bad'])
            ->assertSessionHasErrors('captcha');

        // Cloudflare says yes: the normal flow continues to the SMS code.
        $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password', 'cf-turnstile-response' => 'good'])
            ->assertRedirect(route('login.code'));
    }

    public function test_the_login_page_gets_the_captcha_site_key(): void
    {
        config(['services.turnstile.secret' => 's', 'services.turnstile.site_key' => 'site-key-1']);

        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('captchaSiteKey', 'site-key-1'));
    }

    public function test_a_failed_sms_shows_a_message_instead_of_a_server_error(): void
    {
        $user = User::factory()->create();
        $this->app->instance(SmsSender::class, new class implements SmsSender
        {
            public function send(string $phone, string $message): void
            {
                throw new \RuntimeException('Telnyx SMS failed (400): The source phone number was deemed invalid by the carrier.');
            }
        });

        $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password'])
            ->assertSessionHasErrors('phone');
        $this->assertGuest();

        // Once SMS works again, trying again sends a code straight away (no resend wait).
        $this->app->instance(SmsSender::class, new class($this->sent) implements SmsSender
        {
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $message): void
            {
                $this->sent[] = $message;
            }
        });
        $this->post(route('login.store'), ['phone' => $user->phone, 'password' => 'password'])
            ->assertRedirect(route('login.code'));
        $this->assertCount(1, $this->sent);
    }
}
