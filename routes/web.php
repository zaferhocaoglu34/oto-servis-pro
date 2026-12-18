<?php

use App\Modules\Core\Http\Controllers\BranchController;
use App\Modules\Core\Http\Controllers\EmployeeController;
use App\Modules\Core\Http\Controllers\RoleController;
use App\Modules\Core\Http\Controllers\SettingsController;
use App\Modules\Panel\Http\Controllers\Auth\LoginController;
use App\Modules\Panel\Http\Controllers\Auth\PasswordResetController;
use App\Modules\Panel\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Modules\Panel\Http\Controllers\BranchSwitchController;
use App\Modules\Panel\Http\Controllers\DashboardController;
use App\Modules\Panel\Http\Controllers\ProfileController;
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
 * İşletme alt alan adları: işletme paneli. Her istekte işletme alt alan adından çözülür ve
 * bağlam kurulur (tenant); panel rotaları oturum, işletme eşleşmesi ve izinle korunur.
 */
// Ayrılmış alt alan adları (admin, api...) bu gruba hiç düşmez; kendi rotalarına gider.
$reservedSubdomains = implode('|', array_map(fn (string $s): string => preg_quote($s, '#'), (array) config('platform.reserved_subdomains', [])));

Route::domain('{subdomain}.'.config('platform.domain'))
    ->where(['subdomain' => '(?!(?:'.$reservedSubdomains.')(?![a-z0-9-]))[a-z0-9-]+'])
    ->middleware('tenant')
    ->group(function (): void {
        Route::get('/davet/{token}', [InvitationController::class, 'show'])->name('invitation.show');
        Route::post('/davet/{token}', [InvitationController::class, 'accept'])
            ->middleware('throttle:10,1')
            ->name('invitation.accept');

        Route::name('panel.')->group(function (): void {
            Route::get('/giris', [LoginController::class, 'show'])->name('login');
            Route::post('/giris', [LoginController::class, 'store'])->middleware('throttle:panel-login')->name('login.store');
            Route::get('/iki-adimli', [TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
            Route::post('/iki-adimli', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:panel-login')->name('two-factor.verify');
            Route::get('/parola-sifirla', [PasswordResetController::class, 'request'])->name('password.request');
            Route::post('/parola-sifirla', [PasswordResetController::class, 'email'])->middleware('throttle:panel-login')->name('password.email');
            Route::get('/parola-sifirla/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
            Route::post('/parola-yenile', [PasswordResetController::class, 'update'])->middleware('throttle:panel-login')->name('password.update');

            Route::middleware(['panel.auth', 'auth.session'])->group(function (): void {
                Route::get('/', DashboardController::class)->name('dashboard');
                Route::post('/cikis', [LoginController::class, 'destroy'])->name('logout');
                Route::post('/sube-sec', BranchSwitchController::class)->name('branch.switch');

                Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
                Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');
                Route::put('/profil/parola', [ProfileController::class, 'password'])->name('profile.password');
                Route::post('/profil/oturumlari-kapat', [ProfileController::class, 'logoutOtherSessions'])->name('profile.sessions');
                Route::get('/profil/iki-adimli', [ProfileController::class, 'twoFactor'])->name('profile.two-factor');
                Route::post('/profil/iki-adimli', [ProfileController::class, 'enableTwoFactor'])->name('profile.two-factor.enable');
                Route::delete('/profil/iki-adimli', [ProfileController::class, 'disableTwoFactor'])->name('profile.two-factor.disable');

                Route::prefix('yonetim')->middleware('izin:personel.yonet')->group(function (): void {
                    Route::get('/personel', [EmployeeController::class, 'index'])->name('staff.index');
                    Route::get('/personel/yeni', [EmployeeController::class, 'create'])->name('staff.create');
                    Route::post('/personel', [EmployeeController::class, 'store'])->name('staff.store');
                    Route::get('/personel/{employee}', [EmployeeController::class, 'edit'])->name('staff.edit');
                    Route::put('/personel/{employee}', [EmployeeController::class, 'update'])->name('staff.update');
                    Route::post('/personel/{employee}/daveti-yeniden-gonder', [EmployeeController::class, 'resendInvitation'])->name('staff.resend');
                    Route::post('/personel/{employee}/pasiflestir', [EmployeeController::class, 'deactivate'])->name('staff.deactivate');

                    Route::get('/roller', [RoleController::class, 'index'])->name('roles.index');
                    Route::get('/roller/yeni', [RoleController::class, 'create'])->name('roles.create');
                    Route::post('/roller', [RoleController::class, 'store'])->name('roles.store');
                    Route::get('/roller/{role}', [RoleController::class, 'edit'])->name('roles.edit');
                    Route::put('/roller/{role}', [RoleController::class, 'update'])->name('roles.update');
                    Route::delete('/roller/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

                    Route::get('/subeler', [BranchController::class, 'index'])->name('branches.index');
                    Route::get('/subeler/yeni', [BranchController::class, 'create'])->name('branches.create');
                    Route::post('/subeler', [BranchController::class, 'store'])->name('branches.store');
                    Route::get('/subeler/{branch}', [BranchController::class, 'edit'])->name('branches.edit');
                    Route::put('/subeler/{branch}', [BranchController::class, 'update'])->name('branches.update');
                });

                Route::get('/yonetim/ayarlar', [SettingsController::class, 'edit'])->middleware('izin:ayar.yonet')->name('settings.edit');
                Route::put('/yonetim/ayarlar', [SettingsController::class, 'update'])->middleware('izin:ayar.yonet')->name('settings.update');
            });
        });
    });
