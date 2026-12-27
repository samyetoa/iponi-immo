<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\PhoneLoginCode;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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

        // Always hash-check (against a dummy when the user is unknown) to avoid revealing which phones exist.
        $valid = Hash::check((string) $request->input('password'), $user?->password ?? Hash::make('dummy'));

        if (! $user || ! $valid) {
            event(new Failed(config('fortify.guard'), $user, [Fortify::username() => $phone]));
            $this->limiter->increment($request);

            throw ValidationException::withMessages([
                Fortify::username() => [trans('auth.failed')],
            ]);
        }

        $this->codes->issue($user);

        $request->session()->put([
            'phone_login.id' => $user->id,
            'phone_login.remember' => $request->boolean('remember'),
        ]);

        return $request->wantsJson()
            ? response()->json(['code_required' => true])
            : redirect()->route('login.code');
    }
}
