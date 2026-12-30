<?php

namespace App\Providers;

use App\Models\User;
use App\Services\ActivityLogService;
use App\Support\Catalog;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // The page lists are cached between visits: note every write, by table. Pages publish theirs as they
        // finish (ShareCatalogRows); a queued job or a console command (the scheduler, the invoice run) here.
        DB::listen(fn (QueryExecuted $query) => Catalog::noteQuery($query->sql));
        Queue::after(function (): void {
            if (Catalog::hasUnpublishedWrites()) {
                Catalog::changed();
            }
        });
        $this->app->terminating(function (): void {
            if ($this->app->runningInConsole() && Catalog::hasUnpublishedWrites()) {
                Catalog::changed();
            }
        });

        // "Last active" on the users page: stamp every successful sign-in (phone code, password, remember cookie).
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_seen_at' => now()])->saveQuietly();
                // Sessions opened under an older number are signed out (see EnsureAccountActive).
                if (request()->hasSession()) {
                    request()->session()->put('session_version', (int) $event->user->session_version);
                }
                // Keep the sign-in (when, from where) for the tenant's login log.
                app(ActivityLogService::class)->record('auth.login', 'Signed in', null, [], $event->user);
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
