<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sign-in and account rules found by the pentest: each one used to be bypassable. */
class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{0: string, 1: string}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->app->instance(SmsSender::class, new class($this->sent) implements SmsSender
        {
            /** @param  list<array{0: string, 1: string}>  $sent */
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }
        });
    }

    private function user(string $role = 'Administrator', array $attrs = []): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->value('id'), 'active' => true, ...$attrs]);
    }

    private function lastCode(): ?string
    {
        return preg_match('/\b(\d{6})\b/', (string) (end($this->sent)[1] ?? ''), $m) ? $m[1] : null;
    }

    public function test_a_deactivated_account_cannot_sign_in_and_gets_no_code(): void
    {
        $user = $this->user('Accountant', ['active' => false]);

        $this->post('/login', ['phone' => $user->phone, 'password' => 'password'])->assertSessionHasErrors('phone');
        $this->assertSame([], $this->sent);
        $this->assertGuest();
    }

    public function test_deactivating_an_account_cuts_its_open_session(): void
    {
        $user = $this->user('Accountant');
        $this->actingAs($user)->get('/dashboard')->assertOk();

        $user->update(['active' => false]);

        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_account_deactivated_while_its_code_is_on_the_way_is_not_signed_in(): void
    {
        $user = $this->user('Accountant');
        $this->post('/login', ['phone' => $user->phone, 'password' => 'password'])->assertRedirect(route('login.code'));
        $user->update(['active' => false]);

        $this->post('/login/code', ['code' => $this->lastCode()])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_user_with_an_authenticator_app_must_also_give_its_code(): void
    {
        $user = $this->user();
        $user->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();

        $this->post('/login', ['phone' => $user->phone, 'password' => 'password']);
        $this->post('/login/code', ['code' => $this->lastCode()])->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
        $this->get('/two-factor-challenge')->assertOk();
    }

    public function test_redoing_the_password_step_does_not_send_more_texts(): void
    {
        $user = $this->user();

        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', ['phone' => $user->phone, 'password' => 'password'])->assertRedirect(route('login.code'));
        }
        $this->assertCount(1, $this->sent);

        // The one code sent still signs in.
        $this->post('/login/code', ['code' => $this->lastCode()]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_viewer_cannot_send_reminders(): void
    {
        $this->actingAs($this->user('Viewer'))->post('/reminders', ['invoices' => ['inv-1'], 'channels' => ['SMS']])->assertForbidden();
        $this->assertSame([], $this->sent);
    }

    public function test_nobody_deletes_their_own_account(): void
    {
        $tenantUser = $this->user('Tenant');
        Tenant::create(['user_id' => $tenantUser->id, 'business_name' => 'B', 'contact_name' => 'C', 'joined_date' => '2026-01-01']);

        foreach ([$tenantUser, $this->user('Accountant'), $this->user()] as $user) {
            $this->actingAs($user)->delete('/settings/profile', ['password' => 'password'])->assertSessionHasErrors('password');
            $this->assertNotNull($user->fresh(), "{$user->role->name} deleted their own account");
        }
    }
}
