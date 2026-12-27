<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/** Cloudflare Turnstile check. Disabled (always passes) while no secret key is configured. */
class Captcha
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function enabled(): bool
    {
        return filled(config('services.turnstile.secret')) && filled(config('services.turnstile.site_key'));
    }

    public function siteKey(): ?string
    {
        return $this->enabled() ? config('services.turnstile.site_key') : null;
    }

    public function passes(?string $token, ?string $ip): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        if (! is_string($token) || $token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            return (bool) Http::asForm()->timeout(5)->post(self::VERIFY_URL, [
                'secret' => config('services.turnstile.secret'),
                'response' => $token,
                'remoteip' => $ip,
            ])->json('success', false);
        } catch (Throwable $e) {
            report($e);

            return false; // fail closed: no verification, no login
        }
    }
}
