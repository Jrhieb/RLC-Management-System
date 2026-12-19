<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAccountApproval;
use App\Http\Middleware\EnsureStaffAccess;
use App\Http\Middleware\RequirePasswordConfirmation;
use App\Mail\BrevoTransport;
use App\Services\PpiScorecardResolver;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

/**
 * Ang app-wide bindings at bootstrapping.
 *
 * Para saan: dito naka-register ang PPI resolver, Brevo mail transport,
 * export rate limiter, at persistent Livewire middleware.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PpiScorecardResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        RateLimiter::for('exports', fn (Request $request): Limit => Limit::perMinute(10)->by($request->user()->getAuthIdentifier()));
        Mail::extend('brevo', fn (array $config = []): BrevoTransport => new BrevoTransport((string) ($config['key'] ?? '')));
        Livewire::addPersistentMiddleware([
            EnsureAccountApproval::class, EnsureStaffAccess::class,
            EnsureEmailIsVerified::class, RequirePasswordConfirmation::class,
        ]);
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
