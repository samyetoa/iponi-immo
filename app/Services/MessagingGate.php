<?php

namespace App\Services;

use App\Models\MessageLog;
use App\Models\MessagingProvider;
use App\Models\User;
use Closure;
use RuntimeException;
use Throwable;

/**
 * Every SMS and email goes through here: it checks the channel's provider is on and under its monthly limit,
 * sends, and writes the outcome to message_logs (sent, failed, or blocked when not allowed to send).
 */
class MessagingGate
{
    /**
     * @param  Closure(): mixed  $send  does the actual sending
     *
     * @throws RuntimeException when blocked; whatever $send throws when it fails (after being logged)
     */
    public function send(string $channel, string $recipient, ?string $subject, Closure $send): void
    {
        // An account without an email has a placeholder address: there is nobody to write to.
        if ($channel === MessagingProvider::EMAIL && str_ends_with($recipient, User::NO_EMAIL_DOMAIN)) {
            return;
        }

        $provider = MessagingProvider::default($channel);

        if ($provider && ! $provider->canSend()) {
            $reason = $provider->enabled ? "Monthly {$channel} limit reached ({$provider->monthly_limit})." : ucfirst($channel).' provider is turned off.';
            $this->log($provider, $channel, $recipient, $subject, MessageLog::BLOCKED, $reason);

            throw new RuntimeException($reason);
        }

        try {
            $send();
        } catch (Throwable $e) {
            $this->log($provider, $channel, $recipient, $subject, MessageLog::FAILED, $e->getMessage());

            throw $e;
        }

        $this->log($provider, $channel, $recipient, $subject, MessageLog::SENT);
    }

    private function log(?MessagingProvider $provider, string $channel, string $recipient, ?string $subject, string $status, ?string $error = null): void
    {
        MessageLog::create([
            'messaging_provider_id' => $provider?->id, 'channel' => $channel, 'driver' => $provider->driver ?? 'unknown',
            'recipient' => $recipient, 'subject' => $subject !== null ? mb_substr($subject, 0, 120) : null,
            'status' => $status, 'error' => $error !== null ? mb_substr($error, 0, 1000) : null, 'sent_at' => now(),
        ]);
    }
}
