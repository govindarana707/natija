<?php

namespace App\Providers;

use App\Http\Requests\StaffLoginRequest;
use App\Session\StaffDatabaseSessionHandler;
use App\Validation\FailClosedPasswordVerifier;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->extend(UncompromisedVerifier::class, fn ($verifier, $app) => new FailClosedPasswordVerifier($app->make(Factory::class), 5));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('staff-login', fn (Request $request): array => [
            Limit::perMinute(5)->by('staff-identifier:'.hash('sha256', StaffLoginRequest::normalizeIdentifier($request->input('identifier')).'|'.$request->ip())),
            Limit::perMinute(20)->by('staff-ip:'.$request->ip()),
        ]);
        $this->app['session']->extend('database', fn ($app) => new StaffDatabaseSessionHandler(
            $app['db']->connection(config('session.connection')), config('session.table'),
            config('session.lifetime'), $app,
        ));
    }
}
