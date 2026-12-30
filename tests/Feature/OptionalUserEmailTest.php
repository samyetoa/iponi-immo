<?php

namespace Tests\Feature;

use App\Models\MessagingProvider;
use App\Models\User;
use App\Services\MessagingGate;
use App\Services\Sms\SmsSender;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Staff sign in by phone and SMS: their email may be left empty. */
class OptionalUserEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoUsersSeeder::class);
        $this->app->instance(SmsSender::class, new class implements SmsSender
        {
            public function send(string $phone, string $message): void {}
        });
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
    }

    private function createUser(string $phone, ?string $email = ''): User
    {
        $this->actingAs($this->admin)->post('/configuration/users', [
            'name' => 'Awa', 'email' => $email, 'phone' => $phone, 'role' => 'Accountant', 'password' => 'Temporary-99x',
        ])->assertSessionHasNoErrors();

        return User::latest('id')->firstOrFail();
    }

    public function test_several_users_can_be_created_without_an_email_and_the_placeholder_is_not_shown(): void
    {
        $one = $this->createUser('677123401');
        $two = $this->createUser('677123402', null);

        $this->assertNotSame($one->email, $two->email);
        $this->assertFalse($one->hasRealEmail());
        $this->get('/configuration/users')->assertInertia(fn ($p) => $p
            ->where('users', fn ($users) => collect($users)->firstWhere('id', (string) $one->id)['email'] === ''));
    }

    public function test_an_email_can_be_added_removed_and_must_still_be_valid_and_unique(): void
    {
        $user = $this->createUser('677123401');
        $url = "/configuration/users/{$user->id}";
        $body = ['name' => 'Awa', 'phone' => '677123401'];

        $placeholder = $user->email;
        $this->patch($url, [...$body, 'email' => ''])->assertSessionHasNoErrors();
        $this->assertSame($placeholder, $user->fresh()->email);
        $this->patch($url, [...$body, 'email' => 'nope'])->assertSessionHasErrors('email');
        $this->patch($url, [...$body, 'email' => 'admin@boutikflow.cm'])->assertSessionHasErrors('email');
        $this->patch($url, [...$body, 'email' => 'awa@example.cm'])->assertSessionHasNoErrors();
        $this->assertSame('awa@example.cm', $user->fresh()->email);
        $this->patch($url, [...$body, 'email' => ''])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasRealEmail());
    }

    public function test_a_user_without_an_email_can_save_their_own_profile(): void
    {
        $user = $this->createUser('677123401');
        $user->update(['must_change_password' => false]);

        $this->actingAs($user)->patch('/configuration/profile', ['name' => 'Awa B', 'title' => '', 'email' => '', 'phone' => '677123401'])->assertSessionHasNoErrors();
        $this->assertSame('Awa B', $user->fresh()->name);
    }

    public function test_nothing_is_emailed_to_a_placeholder(): void
    {
        $sent = 0;
        app(MessagingGate::class)->send(MessagingProvider::EMAIL, User::placeholderEmail(), 'Hi', function () use (&$sent) {
            $sent++;
        });
        $this->assertSame(0, $sent);
    }
}
