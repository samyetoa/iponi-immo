<?php

namespace Tests\Unit;

use App\Services\Sms\TelnyxSmsSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class TelnyxSmsSenderTest extends TestCase
{
    public function test_it_posts_the_message_to_the_telnyx_api(): void
    {
        Http::fake(['api.telnyx.com/*' => Http::response(['data' => ['id' => 'x']], 200)]);

        (new TelnyxSmsSender('KEY123', 'BoutikFlow', 'prof-1'))->send('+237 699 00 11 22', 'Your code is 123456');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.telnyx.com/v2/messages'
            && $r->hasHeader('Authorization', 'Bearer KEY123')
            && $r['to'] === '+237699001122'
            && $r['from'] === 'BoutikFlow'
            && $r['messaging_profile_id'] === 'prof-1'
            && $r['text'] === 'Your code is 123456');
    }

    public function test_it_throws_the_telnyx_error_when_sending_fails(): void
    {
        Http::fake(['api.telnyx.com/*' => Http::response(['errors' => [['title' => 'Invalid', 'detail' => 'Invalid destination']]], 422)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid destination');

        (new TelnyxSmsSender('KEY123', '+15550001111'))->send('+237699001122', 'hi');
    }
}
