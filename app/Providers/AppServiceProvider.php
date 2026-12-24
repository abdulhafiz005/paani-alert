<?php

namespace App\Providers;

use App\Support\DeviceHash;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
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
        $this->configureTrustedProxies();
        $this->configureRateLimiting();
    }

    /**
     * Configure trusted proxies from config so real client IPs resolve behind load balancers.
     */
    protected function configureTrustedProxies(): void
    {
        $trustedProxies = config('paani.trusted_proxies');

        if (! is_string($trustedProxies) || trim($trustedProxies) === '') {
            return;
        }

        $proxies = trim($trustedProxies) === '*'
            ? '*'
            : array_values(array_filter(array_map('trim', explode(',', $trustedProxies))));

        if ($proxies === []) {
            return;
        }

        TrustProxies::at($proxies);
        TrustProxies::withHeaders(
            Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO
            | Request::HEADER_X_FORWARDED_AWS_ELB,
        );
    }

    /**
     * Configure rate limiters for anonymous reporting endpoints.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('supply-reports', function (Request $request): array {
            $ip = $request->ip() ?? 'unknown';
            $deviceHash = DeviceHash::fromRequest($request);
            $deviceLimit = max(1, (int) config('paani.rate_limits.supply_per_device_per_minute', 10));
            $ipLimit = max(1, (int) config('paani.rate_limits.supply_per_ip_per_minute', 60));

            return [
                Limit::perMinute($deviceLimit)->by('supply:device:'.$deviceHash.'|'.$ip),
                Limit::perMinute($ipLimit)->by('supply:ip:'.$ip),
            ];
        });

        RateLimiter::for('supply-interpret', function (Request $request): array {
            $ip = $request->ip() ?? 'unknown';
            $deviceHash = DeviceHash::fromRequest($request);

            return [
                Limit::perMinute(max(1, (int) config('paani.free_text.rate_limits.per_device_per_minute', 5)))->by('interpret:device:'.$deviceHash.'|'.$ip),
                Limit::perHour(max(1, (int) config('paani.free_text.rate_limits.per_device_per_hour', 30)))->by('interpret:device-hour:'.$deviceHash.'|'.$ip),
                Limit::perMinute(max(1, (int) config('paani.free_text.rate_limits.per_ip_per_minute', 30)))->by('interpret:ip:'.$ip),
            ];
        });

        RateLimiter::for('tanker-location', function (Request $request): Limit {
            $token = $request->route('driverToken');
            $perMinute = max(1, (int) config('paani.tanker.rate_limits.location_per_minute', 30));

            return Limit::perMinute($perMinute)->by('tanker:location:'.hash('sha256', is_string($token) ? $token : ''));
        });

        RateLimiter::for('leak-reports', function (Request $request): array {
            $ip = $request->ip() ?? 'unknown';
            $deviceHash = DeviceHash::fromRequest($request);
            $deviceLimit = max(1, (int) config('paani.rate_limits.leak_per_device_per_minute', 5));
            $ipLimit = max(1, (int) config('paani.rate_limits.leak_per_ip_per_minute', 20));

            return [
                Limit::perMinute($deviceLimit)->by('leak:device:'.$deviceHash.'|'.$ip),
                Limit::perMinute($ipLimit)->by('leak:ip:'.$ip),
            ];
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
