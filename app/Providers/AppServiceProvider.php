<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Laravel hashes the key per limiter name, but limits inside one limiter need distinct keys.
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(5)->by('minute:'.$request->ip()),
            Limit::perDay(20)->by('day:'.$request->ip()),
        ]);

        // On top of the per-account limit in LoginRequest: stops one IP trying many accounts.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        // Anything that sends mail to an address the user typed in.
        RateLimiter::for('outgoing-mail', fn (Request $request) => [
            Limit::perMinute(10)->by('minute:'.$request->user()->id),
            Limit::perDay(30)->by('day:'.$request->user()->id),
        ]);

        // PDF rendering and Spotify imports.
        RateLimiter::for('expensive', fn (Request $request) => Limit::perMinute(10)->by($request->user()->id));

        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
    }
}
