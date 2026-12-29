<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PhoneLoginCode;
use App\Services\Sms\SmsSender;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CameroonPhoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(SmsSender::class, new class implements SmsSender
        {
            public function send(string $phone, string $message): void {}
        });
    }

    public function test_a_number_typed_without_country_code_gets_237(): void
    {
        foreach (['671178965', '6 71 17 89 65', '0671178965', '237671178965', '00237671178965', '+237 671 178 965'] as $typed) {
            $this->assertSame('+237671178965', PhoneLoginCode::normalizePhone($typed), $typed);
        }
        $this->assertSame('+33612345678', PhoneLoginCode::normalizePhone('+33 6 12 34 56 78'));
        $this->assertSame('', PhoneLoginCode::normalizePhone(''));
    }

    public function test_a_user_created_with_a_local_number_is_saved_with_237(): void
    {
        $this->seed(DemoUsersSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();

        $this->actingAs($admin)->post('/configuration/users', [
            'name' => 'Paul Mbarga', 'email' => 'paul@example.cm', 'phone' => '6 55 44 33 22',
            'role' => 'Accountant', 'password' => 'Secret#2026', 'active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(User::where('phone', '+237655443322')->exists());
    }

    public function test_the_same_number_typed_differently_is_refused_as_a_duplicate(): void
    {
        $this->seed(DemoUsersSeeder::class);
        $admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        User::factory()->create(['phone' => '+237655443322']);

        $this->actingAs($admin)->post('/configuration/users', [
            'name' => 'Paul Mbarga', 'email' => 'paul@example.cm', 'phone' => '655443322',
            'role' => 'Accountant', 'password' => 'Secret#2026', 'active' => true,
        ])->assertSessionHasErrors('phone');
    }

    public function test_sign_in_works_without_typing_237(): void
    {
        User::factory()->create(['phone' => '+237655443322']);

        $this->post(route('login.store'), ['phone' => '655 44 33 22', 'password' => 'password'])
            ->assertRedirect(route('login.code'));
    }

    public function test_old_numbers_saved_without_237_are_fixed(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['phone' => '650093238']);

        (require database_path('migrations/2026_12_29_000001_add_cameroon_code_to_saved_phones.php'))->up();

        $this->assertSame('+237650093238', $user->fresh()->phone);
    }
}
