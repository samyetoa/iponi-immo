<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\SendPhoneLoginCode;
use App\Actions\Fortify\VerifyCaptcha;
use App\Services\Captcha;
use App\Services\Sms\LogSmsSender;
use App\Services\MessagingGate;
use App\Services\Sms\SmsSender;
use App\Services\Sms\TrackedSmsSender;
use Illuminate\Cache\RateLimiting\Limit;
use App\Services\PhoneLoginCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SmsSender::class, fn ($app) => new TrackedSmsSender(
            match (config('services.sms.driver')) {
                default => new LogSmsSender,
            },
            $app->make(MessagingGate::class),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        Fortify::authenticateThrough(fn () => [
            config('fortify.limiters.login') ? null : EnsureLoginIsNotThrottled::class,
            VerifyCaptcha::class,
            SendPhoneLoginCode::class,
        ]);
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'captchaSiteKey' => app(Captcha::class)->siteKey(),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/Register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            // Too many attempts: send the visitor back to the form with a message, not a bare 429 page.
            $tooMany = fn (Request $request, array $headers) => back()->withErrors([
                Fortify::username() => trans('auth.throttle', ['seconds' => (int) ($headers['Retry-After'] ?? 60), 'minutes' => (int) ceil(($headers['Retry-After'] ?? 60) / 60)]),
            ]);

            return [
                // One phone number from one address: 5 a minute.
                Limit::perMinute(5)->by($throttleKey)->response($tooMany),
                // One address trying many phone numbers: 20 a minute.
                Limit::perMinute(20)->by('ip|'.$request->ip())->response($tooMany),
                // One phone number from ANY address (switching IP does not help): 10 per 15 minutes.
                Limit::perMinutes(15, 10)->by('phone|'.PhoneLoginCode::normalizePhone($request->input(Fortify::username())))->response($tooMany),
            ];
        });

        // The SMS code step, per account being signed in to (not per IP): 10 tries per 15 minutes, resends included.
        RateLimiter::for('phone-code', function (Request $request) {
            $tooMany = fn (Request $request, array $headers) => back()->withErrors([
                'code' => __('Too many attempts. Please try again later.'),
            ]);

            return [
                Limit::perMinutes(15, 10)->by('code|'.($request->session()->get('phone_login.id') ?? $request->ip()))->response($tooMany),
                Limit::perMinute(20)->by('code-ip|'.$request->ip())->response($tooMany),
            ];
        });
    }
}
