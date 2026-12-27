<?php

namespace App\Services;

use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\Cache;

class PhoneLoginCode
{
    public const LENGTH = 6;

    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public function __construct(private SmsSender $sms) {}

    public static function normalizePhone(?string $phone): string
    {
        return preg_replace('/[^\d+]/', '', (string) $phone) ?? '';
    }

    public function issue(User $user): void
    {
        $code = $this->fixedCode() ?? str_pad((string) random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);

        Cache::put($this->key($user), ['hash' => $this->hash($code), 'attempts' => 0], now()->addMinutes(self::TTL_MINUTES));
        Cache::put($this->sentKey($user), true, now()->addSeconds(self::RESEND_SECONDS));

        $this->sms->send($user->phone, __('Your verification code is :code. It expires in :minutes minutes.', [
            'code' => $code,
            'minutes' => self::TTL_MINUTES,
        ]));
    }

    public function canResend(User $user): bool
    {
        return ! Cache::has($this->sentKey($user));
    }

    /** Returns true on success; a code is single-use and dies after too many wrong tries. */
    public function verify(User $user, string $input): bool
    {
        $entry = Cache::get($this->key($user));

        if (! $entry || $entry['attempts'] >= self::MAX_ATTEMPTS) {
            return false;
        }

        if (hash_equals($entry['hash'], $this->hash($input))) {
            Cache::forget($this->key($user));

            return true;
        }

        $entry['attempts']++;
        Cache::put($this->key($user), $entry, now()->addMinutes(self::TTL_MINUTES));

        return false;
    }

    /** Testing aid: LOGIN_CODE_FIXED is honoured ONLY when APP_ENV=local. Never set it in production. */
    private function fixedCode(): ?string
    {
        $fixed = config('services.sms.fixed_code');

        return app()->environment('local') && is_string($fixed) && preg_match('/^\d{'.self::LENGTH.'}$/', $fixed)
            ? $fixed
            : null;
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, config('app.key'));
    }

    private function key(User $user): string
    {
        return "phone-login-code:{$user->id}";
    }

    private function sentKey(User $user): string
    {
        return "phone-login-sent:{$user->id}";
    }
}
