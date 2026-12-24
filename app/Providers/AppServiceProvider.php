<?php

namespace App\Providers;

use App\Support\DeviceHash;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->configureRateLimiting();
    }

    /**
     * Configure rate limiters for anonymous reporting endpoints.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('supply-reports', fn (Request $request): Limit => Limit::perMinute(10)
            ->by(DeviceHash::fromRequest($request).'|'.($request->ip() ?? 'unknown')));

        RateLimiter::for('leak-reports', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(DeviceHash::fromRequest($request).'|'.($request->ip() ?? 'unknown')));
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
