<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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
        RateLimiter::for('auth', fn ($r) => Limit::perMinute(10)->by($r->ip()));
        RateLimiter::for('api', fn ($r) => Limit::perMinute(120)->by($r->user()?->id ?? $r->ip()));
        ResetPassword::createUrlUsing(fn ($user, $token) => config('app.frontend_url').'/reset-password?token='.$token.'&email='.urlencode($user->email));
    }
}
