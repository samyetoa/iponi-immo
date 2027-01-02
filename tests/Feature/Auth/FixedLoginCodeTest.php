<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\PhoneLoginCode;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FixedLoginCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_fixed_code_signs_in_without_sending_anything(): void
    {
        config(['services.sms.fixed_code' => '123456']);
        $this->mock(SmsSender::class)->shouldNotReceive('send');
        $user = User::factory()->create(['phone' => '+237671178965']);
        $codes = app(PhoneLoginCode::class);

        // More often than the hourly SMS limit, which does not apply here.
        for ($i = 0; $i <= PhoneLoginCode::MAX_SENDS_PER_HOUR; $i++) {
            $codes->issue($user);
        }

        $this->assertSame('ok', $codes->verify($user, '123456'));
    }
}
