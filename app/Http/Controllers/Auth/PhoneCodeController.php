<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Messenger;
use App\Services\PhoneLoginCode;
use App\Services\TooManyCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PhoneCodeController extends Controller
{
    public function __construct(private PhoneLoginCode $codes) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $user = $this->pendingUser($request);

        if (! $user) {
            return redirect()->route('login');
        }

        return Inertia::render('auth/PhoneCode', [
            // Where the code went: the email of a tenant who gave one, otherwise the phone.
            'phone' => Messenger::channelFor($user) === Messenger::EMAIL ? $this->maskEmail($user->email) : $this->mask($user->phone),
            'length' => PhoneLoginCode::LENGTH,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if (! $user) {
            return redirect()->route('login');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'size:'.PhoneLoginCode::LENGTH, 'alpha_num:ascii'],
        ]);

        $result = $this->codes->verify($user, $data['code']);
        if ($result !== 'ok') {
            throw ValidationException::withMessages(['code' => match ($result) {
                'locked' => __('Too many wrong codes. For your security, try again in :minutes minutes.', ['minutes' => (int) ceil($this->codes->lockedFor($user) / 60)]),
                'wrong' => trans_choice('Wrong code. :count try left.|Wrong code. :count tries left.', $left = $this->codes->attemptsLeft($user), ['count' => $left]),
                default => __('The code is invalid or has expired. Request a new code.'),
            }]);
        }

        $remember = (bool) $request->session()->pull('phone_login.remember', false);
        $request->session()->forget('phone_login.id');

        // Deactivated while the code was on its way.
        if (! $user->active) {
            return redirect()->route('login')->withErrors(['phone' => __('This account has been deactivated.')]);
        }

        // An authenticator app turned on: its code is the last step (Fortify's challenge signs the user in).
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => $remember]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended($user->isTenant() ? route('tenant.dashboard') : config('fortify.home'));
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if (! $user) {
            return redirect()->route('login');
        }

        if ($this->codes->lockedFor($user) > 0) {
            throw ValidationException::withMessages([
                'code' => __('Too many wrong codes. For your security, try again in :minutes minutes.', ['minutes' => (int) ceil($this->codes->lockedFor($user) / 60)]),
            ]);
        }

        if (! $this->codes->canResend($user)) {
            throw ValidationException::withMessages([
                'code' => __('Please wait a moment before requesting a new code.'),
            ]);
        }

        try {
            $this->codes->issue($user);
        } catch (TooManyCodes $e) {
            throw ValidationException::withMessages([
                'code' => __('Too many sign-in codes were sent to you. Try again in :minutes minutes.', ['minutes' => $e->minutes()]),
            ]);
        } catch (\Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'code' => __('We could not send your sign-in code. Please try again in a few minutes.'),
            ]);
        }

        return back()->with('status', __('A new code has been sent.'));
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get('phone_login.id');

        return $id ? User::find($id) : null;
    }

    private function maskEmail(string $email): string
    {
        [$name, $domain] = explode('@', $email, 2) + [1 => ''];

        return mb_substr($name, 0, 2).str_repeat('•', max(1, mb_strlen($name) - 2)).'@'.$domain;
    }

    private function mask(?string $phone): string
    {
        $phone = (string) $phone;

        return strlen($phone) > 4 ? str_repeat('•', strlen($phone) - 4).substr($phone, -4) : $phone;
    }
}
