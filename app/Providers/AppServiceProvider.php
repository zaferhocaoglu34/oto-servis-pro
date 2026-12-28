<?php

namespace App\Providers;

use App\Modules\Service\Http\Controllers\TrackingController;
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

        // Müşteri takip sayfası: IP başına dakikada 60 açılış (geçersiz kod sınırı TrackingController'da ayrıca).
        $busy = fn (Request $request, array $headers) => app(TrackingController::class)->busy($headers);
        $trackingPages = fn (Request $request) => Limit::perMinute(60)->by('takip|'.$request->ip())->response($busy);
        RateLimiter::for('takip', $trackingPages);

        // Takip sayfasından servis fişi: PDF üretimi işlemci yorar, bağlantı başına dakikada 5.
        RateLimiter::for('takip-fis', fn (Request $request) => [
            $trackingPages($request),
            Limit::perMinute(5)->by('takip-fis|'.hash('sha256', (string) $request->route('token')))->response($busy),
        ]);
    }
}
