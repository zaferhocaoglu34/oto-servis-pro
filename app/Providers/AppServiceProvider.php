<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Geliştirmede tanımsız alan erişimini ve sessiz toplu atamayı hata olarak yakala.
        Model::shouldBeStrict(! $this->app->isProduction());

        Paginator::useBootstrapFive();

        // Süper admin giriş ve 2FA denemeleri: IP başına dakikada 10.
        RateLimiter::for('admin-login', fn (Request $request) => Limit::perMinute(10)->by('admin-login|'.$request->ip()));

        // İşletme paneli giriş, 2FA ve parola sıfırlama: IP başına dakikada 10 (hesap kilidi ayrıca).
        RateLimiter::for('panel-login', fn (Request $request) => Limit::perMinute(10)->by('panel-login|'.$request->ip()));
    }
}
