<?php

namespace Tests\Feature;

use App\Models\MessageLog;
use App\Models\MessagingProvider;
use App\Models\Role;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class MessagingProvidersTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_providers_exist_after_migration(): void
    {
        $this->assertSame('log', MessagingProvider::default('sms')->driver);
        $this->assertSame('resend', MessagingProvider::default('email')->driver);
    }

    public function test_sent_sms_is_logged_and_counted(): void
    {
        app(SmsSender::class)->send('+237600000000', 'Hello');

        $this->assertSame(1, MessagingProvider::default('sms')->sentThisMonth());
        $this->assertDatabaseHas('message_logs', ['channel' => 'sms', 'recipient' => '+237600000000', 'status' => 'sent']);
    }

    public function test_sms_is_blocked_at_the_monthly_limit_and_when_off(): void
    {
        $provider = MessagingProvider::default('sms');
        $provider->update(['monthly_limit' => 1]);
        app(SmsSender::class)->send('+237600000000', 'one');

        try {
            app(SmsSender::class)->send('+237600000000', 'two');
            $this->fail('Second SMS should be blocked');
        } catch (RuntimeException) {
        }
        $this->assertDatabaseHas('message_logs', ['status' => 'blocked']);
        $this->assertSame(1, $provider->sentThisMonth());

        $provider->update(['monthly_limit' => 0, 'enabled' => false]);
        $this->expectException(RuntimeException::class);
        app(SmsSender::class)->send('+237600000000', 'three');
    }

    public function test_saving_providers_ignores_any_api_key_and_settings_page_shows_usage(): void
    {
        $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Administrator'])->id]);

        $this->actingAs($admin)->patch('/configuration/general', [
            'section' => 'providers',
            'sms' => ['driver' => 'twilio', 'sender' => 'Boutik', 'enabled' => true, 'monthlyLimit' => 50],
            'email' => ['driver' => 'resend', 'sender' => 'a@b.cm', 'enabled' => true, 'monthlyLimit' => 70],
        ])->assertRedirect();

        $sms = MessagingProvider::default('sms');
        // Who sends is the server's configuration, not something the page can change.
        $this->assertSame(config('services.sms.driver'), $sms->driver);
        $this->assertNull($sms->api_key);
        $this->assertSame(1, MessagingProvider::where('channel', 'sms')->where('is_default', true)->count());

        MessageLog::create(['channel' => 'sms', 'driver' => 'twilio', 'recipient' => '+1', 'status' => 'sent', 'sent_at' => now()]);

        $this->actingAs($admin)->get('/configuration/general')->assertInertia(fn ($p) => $p
            ->where('appSettings.providers.sms.monthlyLimit', 50)
            ->missing('appSettings.providers.sms.apiKey')
            ->missing('appSettings.providers.sms.hasKey')
            ->where('usage.sms.thisMonth', 1)
            ->has('usage.recent', 1));
    }
}
