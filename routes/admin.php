<?php

use App\Modules\Platform\Http\Controllers\Admin\AdminLoginController;
use App\Modules\Platform\Http\Controllers\Admin\DashboardController;
use App\Modules\Platform\Http\Controllers\Admin\TwoFactorController;
use App\Modules\Provisioning\Http\Controllers\Admin\RegistrationRequestController;
use App\Modules\Provisioning\Http\Controllers\Admin\TenantController;
use Illuminate\Support\Facades\Route;

/*
 * Süper admin paneli: admin.<alan adı>. İşletme panelinden tamamen ayrı oturum (admin guard).
 */
Route::middleware('guest:admin')->group(function (): void {
    Route::get('/login', [AdminLoginController::class, 'show'])->name('login');
    Route::post('/login', [AdminLoginController::class, 'store'])
        ->middleware('throttle:admin-login')
        ->name('login.store');

    Route::get('/two-factor', [TwoFactorController::class, 'showChallenge'])->name('two-factor.challenge');
    Route::post('/two-factor', [TwoFactorController::class, 'verifyChallenge'])
        ->middleware('throttle:admin-login')
        ->name('two-factor.verify');

    Route::get('/two-factor/setup', [TwoFactorController::class, 'showSetup'])->name('two-factor.setup');
    Route::post('/two-factor/setup', [TwoFactorController::class, 'confirmSetup'])
        ->middleware('throttle:admin-login')
        ->name('two-factor.confirm');
});

Route::middleware('admin.auth')->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::post('/logout', [AdminLoginController::class, 'destroy'])->name('logout');

    Route::get('/isletmeler', [TenantController::class, 'index'])->name('tenants.index');
    Route::get('/isletmeler/yeni', [TenantController::class, 'create'])->name('tenants.create');
    Route::post('/isletmeler', [TenantController::class, 'store'])->name('tenants.store');
    Route::get('/isletmeler/{tenant}', [TenantController::class, 'show'])->name('tenants.show');
    Route::post('/isletmeler/{tenant}/kuruluma-devam', [TenantController::class, 'resume'])->name('tenants.resume');
    Route::post('/isletmeler/{tenant}/daveti-yeniden-gonder', [TenantController::class, 'resendInvitation'])->name('tenants.resend-invitation');

    Route::get('/kayit-talepleri', [RegistrationRequestController::class, 'index'])->name('registrations.index');
});
