<?php

namespace App\Providers;

use App\Contracts\FcmAccessTokenProvider;
use App\Contracts\GoogleIdTokenVerifier;
use App\Services\GoogleAccessTokenVerifier;
use App\Services\GoogleServiceAccountTokenProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GoogleIdTokenVerifier::class, GoogleAccessTokenVerifier::class);
        $this->app->bind(FcmAccessTokenProvider::class, GoogleServiceAccountTokenProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api-login', function (Request $request): Limit {
            $emailInput = $request->input('email', '');
            $email = is_string($emailInput) ? Str::lower(trim($emailInput)) : '';

            return Limit::perMinute((int) config('aiot.rate_limits.login_per_minute', 5))
                ->by($request->ip().'|'.$email);
        });

        RateLimiter::for('api-user', function (Request $request): Limit {
            return Limit::perMinute((int) config('aiot.rate_limits.api_per_minute', 60))
                ->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('device-ingest', function (Request $request): Limit {
            $deviceId = $request->attributes->get('device')?->getKey();

            return Limit::perMinute((int) config('aiot.rate_limits.device_per_minute', 120))
                ->by('device:'.($deviceId ?? $request->ip()));
        });
    }
}
