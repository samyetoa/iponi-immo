<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PhoneLoginCode;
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
            'phone' => $this->mask($user->phone),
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
            'code' => ['required', 'digits:'.PhoneLoginCode::LENGTH],
        ]);

        if (! $this->codes->verify($user, $data['code'])) {
            throw ValidationException::withMessages([
                'code' => __('The code is invalid or has expired.'),
            ]);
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

        if (! $this->codes->canResend($user)) {
            throw ValidationException::withMessages([
                'code' => __('Please wait a moment before requesting a new code.'),
            ]);
        }

        try {
            $this->codes->issue($user);
        } catch (\Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'code' => __('We could not send the SMS code to this number. Please try again in a few minutes.'),
            ]);
        }

        return back()->with('status', __('A new code has been sent.'));
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get('phone_login.id');

        return $id ? User::find($id) : null;
    }

    private function mask(?string $phone): string
    {
        $phone = (string) $phone;

        return strlen($phone) > 4 ? str_repeat('•', strlen($phone) - 4).substr($phone, -4) : $phone;
    }
}
