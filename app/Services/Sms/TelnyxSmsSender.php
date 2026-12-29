<?php

namespace App\Services\Sms;

use App\Services\PhoneLoginCode;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sends SMS through the Telnyx Messaging API (POST /v2/messages).
 * "from" is a Telnyx number in E.164 (+1...) or an alphanumeric sender ID; an alphanumeric
 * sender also needs the messaging profile id it was set up on.
 */
class TelnyxSmsSender implements SmsSender
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $from,
        private readonly ?string $messagingProfileId = null,
    ) {
        if ($apiKey === '' || $from === '') {
            throw new RuntimeException('Telnyx SMS is not configured: set TELNYX_API_KEY and TELNYX_FROM.');
        }
    }

    public function send(string $phone, string $message): void
    {
        $to = self::international($phone);

        $payload = array_filter([
            'from' => $this->from,
            'to' => $to,
            'text' => $message,
            'messaging_profile_id' => $this->messagingProfileId ?: null,
        ]);

        $response = Http::withToken($this->apiKey)
            ->acceptJson()
            ->timeout(15)
            ->post('https://api.telnyx.com/v2/messages', $payload);

        if ($response->failed()) {
            $error = $response->json('errors.0.detail') ?? $response->json('errors.0.title') ?? $response->body();

            throw new RuntimeException("Telnyx SMS failed ({$response->status()}): {$error}");
        }
    }

    /** The number in international form; one typed without its country code is a Cameroon number. */
    public static function international(string $phone): string
    {
        return PhoneLoginCode::normalizePhone($phone);
    }
}
