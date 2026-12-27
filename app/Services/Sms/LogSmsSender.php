<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Development sender: writes the SMS to storage/logs/laravel.log instead of sending it.
 * Replace with a real provider implementation of SmsSender before going to production.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        Log::info("SMS to {$phone}: {$message}");
    }
}
