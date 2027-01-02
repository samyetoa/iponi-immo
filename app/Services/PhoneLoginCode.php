<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class PhoneLoginCode
{
    public const LENGTH = 6;

    /** Letters and digits, without the ones easily mixed up when read from an SMS (0/O, 1/I/L). */
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    /** Wrong codes allowed per account and per hour, whatever the number of codes sent: then the account is locked. */
    public const MAX_FAILURES_PER_HOUR = 10;

    /** SMS codes texted per account and per hour (each one costs money and can be used to flood a phone). */
    public const MAX_SENDS_PER_HOUR = 5;

    public function __construct(private Messenger $messenger) {}

    /**
     * The app is used in Cameroon: a number typed without its country code gets +237.
     * "671178965", "6 71 17 89 65", "0671178965", "237671178965" and "00237671178965" all become +237671178965;
     * a number typed with "+" (another country) is kept as typed, without spaces.
     */
    public static function normalizePhone(?string $phone): string
    {
        $typed = trim((string) $phone);
        $digits = preg_replace('/\D/', '', $typed) ?? '';
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($typed, '+')) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '00')) {
            return '+'.substr($digits, 2);
        }
        $digits = ltrim($digits, '0');

        return str_starts_with($digits, '237') && strlen($digits) === 12 ? '+'.$digits : '+237'.$digits;
    }

    /** @throws TooManyCodes when the hourly number of SMS for this account is used up */
    public function issue(User $user): void
    {
        $fixed = $this->fixedCode();
        if ($fixed !== null) {
            // Testing: nothing is sent, so there is no SMS cost to limit.
            $this->remember($user, $fixed);

            return;
        }

        if (RateLimiter::tooManyAttempts($this->sendsKey($user), self::MAX_SENDS_PER_HOUR)) {
            throw new TooManyCodes(RateLimiter::availableIn($this->sendsKey($user)));
        }
        RateLimiter::hit($this->sendsKey($user), 3600);

        $code = self::randomCode();
        $this->remember($user, $code);

        try {
            // A tenant who gave an email gets the code by email, everyone else by SMS (Messenger).
            $locale = $user->tenant?->language ?: null;
            $this->messenger->send($user, __('Your Iponi Immo sign-in code', [], $locale), __('Your verification code is :code. It expires in :minutes minutes.', [
                'code' => $code,
                'minutes' => self::TTL_MINUTES,
            ], $locale));
        } catch (\Throwable $e) {
            // No code reached the phone: forget it, so trying again sends a new one straight away.
            Cache::forget($this->key($user));
            Cache::forget($this->sentKey($user));
            RateLimiter::decrement($this->sendsKey($user), 3600);

            throw $e;
        }
    }

    private function remember(User $user, string $code): void
    {
        Cache::put($this->key($user), ['hash' => $this->hash($code), 'attempts' => 0], now()->addMinutes(self::TTL_MINUTES));
        Cache::put($this->sentKey($user), true, now()->addSeconds(self::RESEND_SECONDS));
    }

    public function canResend(User $user): bool
    {
        return ! Cache::has($this->sentKey($user));
    }

    /** Seconds before this account may try a code again after too many wrong ones (0 = not locked). */
    public function lockedFor(User $user): int
    {
        return RateLimiter::tooManyAttempts($this->failuresKey($user), self::MAX_FAILURES_PER_HOUR)
            ? max(1, RateLimiter::availableIn($this->failuresKey($user)))
            : 0;
    }

    /**
     * A code is single-use and dies after MAX_ATTEMPTS wrong tries; a locked account is refused even the right code.
     *
     * @return 'ok'|'wrong'|'expired'|'locked'
     */
    public function verify(User $user, string $input): string
    {
        if ($this->lockedFor($user) > 0) {
            return 'locked';
        }

        $entry = Cache::get($this->key($user));

        if (! $entry || $entry['attempts'] >= self::MAX_ATTEMPTS) {
            return 'expired';
        }

        if (hash_equals($entry['hash'], $this->hash(strtoupper(trim($input))))) {
            Cache::forget($this->key($user));
            RateLimiter::clear($this->failuresKey($user));

            return 'ok';
        }

        $entry['attempts']++;
        Cache::put($this->key($user), $entry, now()->addMinutes(self::TTL_MINUTES));
        RateLimiter::hit($this->failuresKey($user), 3600);

        if ($this->lockedFor($user) > 0) {
            return 'locked';
        }

        return $entry['attempts'] >= self::MAX_ATTEMPTS ? 'expired' : 'wrong';
    }

    /** Wrong tries left on the current code. */
    public function attemptsLeft(User $user): int
    {
        $entry = Cache::get($this->key($user));

        return $entry ? max(0, self::MAX_ATTEMPTS - $entry['attempts']) : 0;
    }

    /**
     * Testing aid: when LOGIN_CODE_FIXED holds 6 digits, every account signs in with that code and none is sent.
     * Anyone who knows a password then gets in: remove the variable before real use.
     */
    private function fixedCode(): ?string
    {
        $fixed = config('services.sms.fixed_code');

        return is_string($fixed) && preg_match('/^\d{'.self::LENGTH.'}$/', $fixed)
            ? $fixed
            : null;
    }

    private static function randomCode(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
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

    private function sendsKey(User $user): string
    {
        return "phone-login-sends:{$user->id}";
    }

    private function failuresKey(User $user): string
    {
        return "phone-login-failures:{$user->id}";
    }
}
