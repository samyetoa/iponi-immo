<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\PhoneLoginCode;
use App\Services\TooManyCodes;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Step one of login: check phone + password, then send the 6-digit code.
 * The user is NOT logged in here; that only happens after the code is verified.
 */
class SendPhoneLoginCode
{
    public function __construct(private PhoneLoginCode $codes, private LoginRateLimiter $limiter) {}

    public function handle(Request $request, callable $next)
    {
        $phone = PhoneLoginCode::normalizePhone($request->input(Fortify::username()));
        $user = $phone === '' ? null : User::where('phone', $phone)->first();

        // Always exactly one hash check (against a stored dummy when the user is unknown), so the response
        // time does not reveal which phones have an account.
        $valid = Hash::check((string) $request->input('password'), $user?->password ?? self::dummyHash());

        // A deactivated account fails like a wrong password: no code is texted to it.
        if (! $user || ! $valid || ! $user->active) {
            event(new Failed(config('fortify.guard'), $user, [Fortify::username() => $phone]));
            $this->limiter->increment($request);

            throw ValidationException::withMessages([
                Fortify::username() => [trans('auth.failed')],
            ]);
        }

        // Locked after too many wrong codes: no new SMS until the lock ends.
        if ($locked = $this->codes->lockedFor($user)) {
            throw ValidationException::withMessages([
                Fortify::username() => [__('Too many wrong codes. For your security, try again in :minutes minutes.', ['minutes' => (int) ceil($locked / 60)])],
            ]);
        }

        // Redoing this step must not send another SMS before the resend delay: the code already sent is still good.
        if ($this->codes->canResend($user)) {
            try {
                $this->codes->issue($user);
            } catch (TooManyCodes $e) {
                throw ValidationException::withMessages([
                    Fortify::username() => [__('Too many sign-in codes were sent to you. Try again in :minutes minutes.', ['minutes' => $e->minutes()])],
                ]);
            } catch (\Throwable $e) {
                // The SMS provider refused or is down: say so on the form instead of a server error.
                report($e);

                throw ValidationException::withMessages([
                    Fortify::username() => [__('We could not send your sign-in code. Please try again in a few minutes.')],
                ]);
            }
        }

        $request->session()->put([
            'phone_login.id' => $user->id,
            'phone_login.remember' => $request->boolean('remember'),
        ]);

        return $request->wantsJson()
            ? response()->json(['code_required' => true])
            : redirect()->route('login.code');
    }

    /**
     * A hash of a random password, made once per hashing cost and kept in the cache. Computing it on each
     * request would add a second hash to unknown-phone attempts and make them measurably slower.
     */
    private static function dummyHash(): string
    {
        $key = 'login-dummy-hash:'.config('hashing.driver').':'.config('hashing.bcrypt.rounds');

        return Cache::rememberForever($key, fn () => Hash::make(Str::random(40)));
    }
}
