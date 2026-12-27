<?php

namespace App\Services\Sms;

use App\Models\MessagingProvider;
use App\Services\MessagingGate;

/** Wraps a real SMS sender with the provider switch, the monthly limit and the usage log. */
class TrackedSmsSender implements SmsSender
{
    public function __construct(private readonly SmsSender $inner, private readonly MessagingGate $gate) {}

    public function send(string $phone, string $message): void
    {
        $this->gate->send(MessagingProvider::SMS, $phone, $message, fn () => $this->inner->send($phone, $message));
    }
}
