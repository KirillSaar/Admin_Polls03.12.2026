<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Paginator::defaultView('pagination.default');

        RateLimiter::for('poll-submit', fn (Request $request) => Limit::perMinute(config('polls.submit_per_minute'))
            ->by('poll-submit|'.$request->ip()));

        RateLimiter::for('api-token', fn (Request $request) => Limit::perMinute(config('polls.api_per_minute'))
            ->by('api-token|'.$request->attributes->get('api_token_id')));
    }
}
