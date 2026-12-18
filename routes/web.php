<?php

use App\Modules\Provisioning\Http\Controllers\Public\InvitationController;
use App\Modules\Provisioning\Http\Controllers\Public\RegistrationController;
use Illuminate\Support\Facades\Route;

/*
 * Ana alan adı: tanıtım ve self-service kayıt. Kayıt formu registration.enabled kapalıyken 404 döner.
 */
Route::domain(config('platform.domain'))->group(function (): void {
    Route::get('/', fn () => response('OTO SERVİS PRO', 200));

    Route::middleware('registration.enabled')->prefix('kayit')->name('registration.')->group(function (): void {
        Route::get('/', [RegistrationController::class, 'create'])->name('create');
        Route::post('/', [RegistrationController::class, 'store'])->name('store');
        Route::get('/{registration}/dogrula', [RegistrationController::class, 'showVerify'])->name('verify');
        Route::post('/{registration}/dogrula', [RegistrationController::class, 'verify'])
            ->middleware('throttle:10,1')
            ->name('verify.store');
        Route::post('/{registration}/kodu-yeniden-gonder', [RegistrationController::class, 'resend'])->name('resend');
        Route::get('/{registration}/durum', [RegistrationController::class, 'status'])->name('status');
    });
});

/*
 * İşletme alt alan adları. İşletme paneli rotaları Aşama 4'te (tenant çözümleme ara katmanıyla)
 * eklenecek; bu aşamada yalnızca sahibin davet bağlantısı vardır.
 */
Route::domain('{subdomain}.'.config('platform.domain'))
    ->where(['subdomain' => '[a-z0-9-]+'])
    ->group(function (): void {
        Route::get('/davet/{token}', [InvitationController::class, 'show'])->name('invitation.show');
        Route::post('/davet/{token}', [InvitationController::class, 'accept'])
            ->middleware('throttle:10,1')
            ->name('invitation.accept');
    });
