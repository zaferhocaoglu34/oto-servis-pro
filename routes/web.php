<?php

use App\Modules\Accounting\Http\Controllers\AccountController;
use App\Modules\Accounting\Http\Controllers\CashAccountController;
use App\Modules\Accounting\Http\Controllers\PaymentController;
use App\Modules\Appointment\Http\Controllers\AppointmentController;
use App\Modules\Core\Http\Controllers\BranchController;
use App\Modules\Core\Http\Controllers\EmployeeController;
use App\Modules\Core\Http\Controllers\RoleController;
use App\Modules\Core\Http\Controllers\SettingsController;
use App\Modules\Customer\Http\Controllers\CustomerController;
use App\Modules\Inventory\Http\Controllers\MovementController;
use App\Modules\Inventory\Http\Controllers\ProductController;
use App\Modules\Inventory\Http\Controllers\PurchaseController;
use App\Modules\Inventory\Http\Controllers\StockCountController;
use App\Modules\Inventory\Http\Controllers\SupplierController;
use App\Modules\Inventory\Http\Controllers\TransferController;
use App\Modules\Inventory\Http\Controllers\WarehouseController;
use App\Modules\Panel\Http\Controllers\Auth\LoginController;
use App\Modules\Panel\Http\Controllers\Auth\PasswordResetController;
use App\Modules\Panel\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Modules\Panel\Http\Controllers\BranchSwitchController;
use App\Modules\Panel\Http\Controllers\DashboardController;
use App\Modules\Panel\Http\Controllers\ProfileController;
use App\Modules\Panel\Http\Controllers\SearchController;
use App\Modules\Provisioning\Http\Controllers\Public\InvitationController;
use App\Modules\Provisioning\Http\Controllers\Public\RegistrationController;
use App\Modules\Reporting\Http\Controllers\ReportController;
use App\Modules\Service\Http\Controllers\LaborController;
use App\Modules\Service\Http\Controllers\ServiceApprovalController;
use App\Modules\Service\Http\Controllers\ServiceDocumentController;
use App\Modules\Service\Http\Controllers\ServiceLineController;
use App\Modules\Service\Http\Controllers\ServiceOrderController;
use App\Modules\Service\Http\Controllers\ServiceTrackingController;
use App\Modules\Service\Http\Controllers\TrackingController;
use App\Modules\Vehicle\Http\Controllers\VehicleBrandController;
use App\Modules\Vehicle\Http\Controllers\VehicleController;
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

        // Müşteri takip sayfası (Aşama 9): giriş, oturum ve çerez yok; güvenlik tahmin edilemez kod ve hız sınırıyla.
        Route::withoutMiddleware('web')->name('tracking.')->group(function (): void {
            Route::get('/takip/{token}', [TrackingController::class, 'show'])->middleware('throttle:takip')->name('show');
            Route::get('/takip/{token}/fis', [TrackingController::class, 'receipt'])->middleware('throttle:takip-fis')->name('receipt');
        });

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

                Route::get('/ara', SearchController::class)->middleware('izin:musteri.goruntule|arac.goruntule|servis.goruntule|servis.atanan|stok.goruntule')->name('search');

                // Müşteriler (Aşama 5)
                Route::middleware('izin:musteri.goruntule')->group(function (): void {
                    Route::get('/musteriler', [CustomerController::class, 'index'])->name('customers.index');
                    Route::get('/musteriler/bul', [CustomerController::class, 'lookup'])->name('customers.lookup');
                });
                Route::middleware('izin:musteri.yonet')->group(function (): void {
                    Route::get('/musteriler/yeni', [CustomerController::class, 'create'])->name('customers.create');
                    Route::post('/musteriler', [CustomerController::class, 'store'])->name('customers.store');
                    Route::get('/musteriler/{customer}/duzenle', [CustomerController::class, 'edit'])->name('customers.edit');
                    Route::put('/musteriler/{customer}', [CustomerController::class, 'update'])->name('customers.update');
                });
                Route::middleware('izin:musteri.sil')->group(function (): void {
                    Route::delete('/musteriler/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
                    Route::post('/musteriler/{customer}/anonimlestir', [CustomerController::class, 'anonymize'])->name('customers.anonymize');
                });
                Route::get('/musteriler/{customer}', [CustomerController::class, 'show'])->middleware('izin:musteri.goruntule')->name('customers.show');

                // Araçlar ve marka/model tanımları (Aşama 5)
                Route::get('/araclar', [VehicleController::class, 'index'])->middleware('izin:arac.goruntule')->name('vehicles.index');
                Route::middleware('izin:arac.yonet')->group(function (): void {
                    Route::get('/araclar/yeni', [VehicleController::class, 'create'])->name('vehicles.create');
                    Route::post('/araclar', [VehicleController::class, 'store'])->name('vehicles.store');
                    Route::get('/araclar/{vehicle}/duzenle', [VehicleController::class, 'edit'])->name('vehicles.edit');
                    Route::put('/araclar/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
                    Route::post('/araclar/{vehicle}/devret', [VehicleController::class, 'transfer'])->name('vehicles.transfer');
                    Route::delete('/araclar/{vehicle}', [VehicleController::class, 'destroy'])->name('vehicles.destroy');

                    Route::get('/tanimlar/markalar', [VehicleBrandController::class, 'index'])->name('brands.index');
                    Route::post('/tanimlar/markalar', [VehicleBrandController::class, 'store'])->name('brands.store');
                    Route::post('/tanimlar/markalar/{brand}/durum', [VehicleBrandController::class, 'toggle'])->name('brands.toggle');
                    Route::post('/tanimlar/markalar/{brand}/modeller', [VehicleBrandController::class, 'storeModel'])->name('brands.models.store');
                    Route::post('/tanimlar/markalar/{brand}/modeller/{model}/durum', [VehicleBrandController::class, 'toggleModel'])->name('brands.models.toggle');
                });
                Route::get('/araclar/{vehicle}', [VehicleController::class, 'show'])->middleware('izin:arac.goruntule')->name('vehicles.show');

                // Servis kabul ve takip (Aşama 6). Kayda erişim ayrıca ServiceOrder::visibleTo ile denetlenir.
                Route::get('/servisler', [ServiceOrderController::class, 'index'])->middleware('izin:servis.goruntule|servis.atanan')->name('services.index');
                Route::middleware('izin:servis.yonet')->group(function (): void {
                    Route::get('/servisler/yeni', [ServiceOrderController::class, 'create'])->name('services.create');
                    Route::get('/servisler/arac-bul', [ServiceOrderController::class, 'lookupVehicle'])->name('services.lookup-vehicle');
                    Route::post('/servisler', [ServiceOrderController::class, 'store'])->name('services.store');
                    Route::get('/servisler/{order}/duzenle', [ServiceOrderController::class, 'edit'])->name('services.edit');
                    Route::put('/servisler/{order}', [ServiceOrderController::class, 'update'])->name('services.update');
                    Route::post('/servisler/{order}/onay', [ServiceApprovalController::class, 'store'])->name('services.approvals.store');
                    Route::post('/servisler/{order}/onay/{approval}', [ServiceApprovalController::class, 'respond'])->scopeBindings()->name('services.approvals.respond');
                    Route::put('/servisler/{order}/satirlar/{line}/fiyat', [ServiceLineController::class, 'price'])->scopeBindings()->name('services.lines.price');
                    Route::post('/servisler/{order}/indirim', [ServiceLineController::class, 'discount'])->middleware('izin:servis.indirim')->name('services.discount');
                    Route::post('/servisler/{order}/kapat', [ServiceOrderController::class, 'close'])->middleware('izin:servis.kapat')->name('services.close');
                    Route::post('/servisler/{order}/revizyon', [ServiceOrderController::class, 'startRevision'])->middleware('izin:servis.revize')->name('services.revision.start');
                    Route::post('/servisler/{order}/revizyon/tamamla', [ServiceOrderController::class, 'completeRevision'])->middleware('izin:servis.revize')->name('services.revision.complete');
                    Route::post('/servisler/{order}/satirlar/{line}/ata', [ServiceLineController::class, 'assign'])->scopeBindings()->name('services.lines.assign');
                    Route::post('/servisler/{order}/satirlar/{line}/iptal', [ServiceLineController::class, 'cancel'])->scopeBindings()->name('services.lines.cancel');

                    // Müşteri takibi (Aşama 9)
                    Route::post('/servisler/{order}/takip', [ServiceTrackingController::class, 'store'])->name('services.tracking.store');
                    Route::post('/servisler/{order}/takip/yenile', [ServiceTrackingController::class, 'renew'])->name('services.tracking.renew');
                    Route::delete('/servisler/{order}/takip', [ServiceTrackingController::class, 'destroy'])->name('services.tracking.destroy');
                    Route::get('/servisler/{order}/takip/kart', [ServiceTrackingController::class, 'card'])->name('services.tracking.card');

                    Route::get('/tanimlar/iscilik', [LaborController::class, 'index'])->name('labor.index');
                    Route::post('/tanimlar/iscilik', [LaborController::class, 'store'])->name('labor.store');
                    Route::post('/tanimlar/iscilik/kategoriler', [LaborController::class, 'storeCategory'])->name('labor.categories.store');
                    Route::put('/tanimlar/iscilik/{definition}', [LaborController::class, 'update'])->name('labor.update');
                    Route::post('/tanimlar/iscilik/{definition}/durum', [LaborController::class, 'toggle'])->name('labor.toggle');
                });
                Route::get('/servisler/{order}/dokum', [ServiceOrderController::class, 'statement'])->middleware('izin:servis.goruntule')->name('services.statement');
                Route::get('/servisler/{order}/fis', [ServiceTrackingController::class, 'receipt'])->middleware('izin:servis.goruntule')->name('services.receipt');
                Route::middleware('izin:servis.goruntule|servis.atanan')->group(function (): void {
                    Route::get('/servisler/{order}', [ServiceOrderController::class, 'show'])->name('services.show');
                    Route::get('/servisler/{order}/yazdir', [ServiceOrderController::class, 'print'])->name('services.print');
                    Route::get('/belgeler/{document}', [ServiceDocumentController::class, 'show'])->middleware('signed')->name('documents.show');
                });
                Route::middleware('izin:servis.yonet|servis.atanan')->group(function (): void {
                    Route::get('/servisler/{order}/urun-bul', [ServiceLineController::class, 'products'])->name('services.lines.products');
                    Route::post('/servisler/{order}/durum', [ServiceOrderController::class, 'transition'])->name('services.transition');
                    Route::post('/servisler/{order}/tespit', [ServiceOrderController::class, 'diagnosis'])->name('services.diagnosis');
                    Route::post('/servisler/{order}/satirlar', [ServiceLineController::class, 'store'])->name('services.lines.store');
                    Route::put('/servisler/{order}/satirlar/{line}', [ServiceLineController::class, 'update'])->scopeBindings()->name('services.lines.update');
                    Route::delete('/servisler/{order}/satirlar/{line}', [ServiceLineController::class, 'destroy'])->scopeBindings()->name('services.lines.destroy');
                    Route::post('/servisler/{order}/dosyalar', [ServiceDocumentController::class, 'store'])->name('services.documents.store');
                    Route::delete('/servisler/{order}/dosyalar/{document}', [ServiceDocumentController::class, 'destroy'])->scopeBindings()->name('services.documents.destroy');
                });

                // Parça ve stok (Aşama 7). Maliyet alanları ayrıca maliyet.goruntule ister.
                Route::prefix('stok')->name('stock.')->group(function (): void {
                    Route::middleware('izin:stok.yonet')->group(function (): void {
                        Route::get('/urunler/yeni', [ProductController::class, 'create'])->name('products.create');
                        Route::post('/urunler', [ProductController::class, 'store'])->name('products.store');
                        Route::get('/urunler/{product}/duzenle', [ProductController::class, 'edit'])->name('products.edit');
                        Route::put('/urunler/{product}', [ProductController::class, 'update'])->name('products.update');
                        Route::post('/urunler/{product}/durum', [ProductController::class, 'toggle'])->name('products.toggle');
                        Route::delete('/urunler/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
                        Route::post('/kategoriler', [ProductController::class, 'storeCategory'])->name('categories.store');

                        Route::post('/depolar', [WarehouseController::class, 'store'])->name('warehouses.store');
                        Route::put('/depolar/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');

                        Route::get('/tedarikciler', [SupplierController::class, 'index'])->name('suppliers.index');
                        Route::get('/tedarikciler/yeni', [SupplierController::class, 'create'])->name('suppliers.create');
                        Route::post('/tedarikciler', [SupplierController::class, 'store'])->name('suppliers.store');
                        Route::get('/tedarikciler/{supplier}/duzenle', [SupplierController::class, 'edit'])->name('suppliers.edit');
                        Route::put('/tedarikciler/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
                        Route::delete('/tedarikciler/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');

                        Route::get('/transferler', [TransferController::class, 'index'])->name('transfers.index');
                        Route::get('/transferler/yeni', [TransferController::class, 'create'])->name('transfers.create');
                        Route::post('/transferler', [TransferController::class, 'store'])->name('transfers.store');
                        Route::get('/transferler/{transfer}', [TransferController::class, 'show'])->name('transfers.show');

                        Route::middleware('izin:maliyet.goruntule')->group(function (): void {
                            Route::get('/alislar', [PurchaseController::class, 'index'])->name('purchases.index');
                            Route::get('/alislar/yeni', [PurchaseController::class, 'create'])->name('purchases.create');
                            Route::post('/alislar', [PurchaseController::class, 'store'])->name('purchases.store');
                            Route::get('/alislar/{purchase}', [PurchaseController::class, 'show'])->name('purchases.show');
                            Route::get('/alislar/{purchase}/duzenle', [PurchaseController::class, 'edit'])->name('purchases.edit');
                            Route::put('/alislar/{purchase}', [PurchaseController::class, 'update'])->name('purchases.update');
                            Route::post('/alislar/{purchase}/kesinlestir', [PurchaseController::class, 'post'])->name('purchases.post');
                            Route::post('/alislar/{purchase}/iptal', [PurchaseController::class, 'cancel'])->name('purchases.cancel');
                        });
                    });
                    Route::middleware('izin:stok.sayim')->group(function (): void {
                        Route::get('/sayimlar', [StockCountController::class, 'index'])->name('counts.index');
                        Route::post('/sayimlar', [StockCountController::class, 'store'])->name('counts.store');
                        Route::get('/sayimlar/{count}', [StockCountController::class, 'show'])->name('counts.show');
                        Route::put('/sayimlar/{count}', [StockCountController::class, 'update'])->name('counts.update');
                        Route::post('/sayimlar/{count}/tamamla', [StockCountController::class, 'complete'])->name('counts.complete');
                        Route::post('/sayimlar/{count}/iptal', [StockCountController::class, 'cancel'])->name('counts.cancel');
                        Route::post('/urunler/{product}/duzeltme', [ProductController::class, 'adjust'])->name('products.adjust');
                    });
                    Route::middleware('izin:stok.goruntule')->group(function (): void {
                        Route::get('/', [ProductController::class, 'index'])->name('products.index');
                        Route::get('/kritik', [ProductController::class, 'critical'])->name('products.critical');
                        Route::get('/hareketler', [MovementController::class, 'index'])->name('movements.index');
                        Route::get('/depolar', [WarehouseController::class, 'index'])->name('warehouses.index');
                        Route::get('/urunler/{product}', [ProductController::class, 'show'])->name('products.show');
                    });
                });

                // Cari ve kasa (Aşama 8). Tedarikçi carisi ayrıca maliyet.goruntule ister (denetleyicide).
                Route::name('accounting.')->group(function (): void {
                    Route::middleware('izin:cari.goruntule')->group(function (): void {
                        Route::get('/cari', [AccountController::class, 'index'])->name('index');
                        Route::get('/cari/hesaplar/{account}', [AccountController::class, 'show'])->name('accounts.show');
                    });
                    Route::middleware('izin:cari.tahsilat')->group(function (): void {
                        Route::post('/cari/hesaplar/{account}/tahsilat', [PaymentController::class, 'collect'])->name('payments.collect');
                        Route::get('/cari/tahsilatlar/{payment}/makbuz', [PaymentController::class, 'receipt'])->name('payments.receipt');
                    });
                    Route::middleware('izin:cari.odeme')->group(function (): void {
                        Route::post('/cari/hesaplar/{account}/iade', [PaymentController::class, 'refund'])->name('payments.refund');
                        Route::post('/cari/hesaplar/{account}/odeme', [PaymentController::class, 'paySupplier'])->name('payments.supplier');
                        Route::post('/cari/tahsilatlar/{payment}/iptal', [PaymentController::class, 'cancel'])->name('payments.cancel');
                        Route::post('/cari/hesaplar/{account}/kayit', [AccountController::class, 'storeEntry'])->name('entries.store');
                        Route::post('/cari/hesaplar/{account}/hareketler/{transaction}/ters', [AccountController::class, 'reverseEntry'])->scopeBindings()->name('entries.reverse');
                        Route::put('/cari/hesaplar/{account}/risk-limiti', [AccountController::class, 'riskLimit'])->name('risk-limit');

                        Route::get('/kasa', [CashAccountController::class, 'index'])->name('cash.index');
                        Route::post('/kasa', [CashAccountController::class, 'store'])->name('cash.store');
                        Route::post('/kasa/transfer', [CashAccountController::class, 'transfer'])->name('cash.transfer');
                        Route::get('/kasa/{cashAccount}', [CashAccountController::class, 'show'])->whereNumber('cashAccount')->name('cash.show');
                        Route::put('/kasa/{cashAccount}', [CashAccountController::class, 'update'])->whereNumber('cashAccount')->name('cash.update');
                        Route::post('/kasa/{cashAccount}/hareket', [CashAccountController::class, 'storeMovement'])->whereNumber('cashAccount')->name('cash.movements.store');
                        Route::post('/kasa/{cashAccount}/hareketler/{movement}/ters', [CashAccountController::class, 'reverse'])->whereNumber('cashAccount')->scopeBindings()->name('cash.movements.reverse');
                    });
                });

                // Randevular (Aşama 6)
                Route::get('/randevular', [AppointmentController::class, 'index'])->middleware('izin:randevu.goruntule')->name('appointments.index');
                Route::middleware('izin:randevu.yonet')->group(function (): void {
                    Route::get('/randevular/yeni', [AppointmentController::class, 'create'])->name('appointments.create');
                    Route::post('/randevular', [AppointmentController::class, 'store'])->name('appointments.store');
                    Route::get('/randevular/{appointment}/duzenle', [AppointmentController::class, 'edit'])->name('appointments.edit');
                    Route::put('/randevular/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');
                    Route::post('/randevular/{appointment}/durum', [AppointmentController::class, 'status'])->name('appointments.status');
                });

                // Raporlar (Aşama 10). Her raporun kendi izinleri denetleyicide ayrıca aranır.
                Route::middleware('izin:rapor.servis|rapor.finans|rapor.stok')->group(function (): void {
                    Route::get('/raporlar', [ReportController::class, 'index'])->name('reports.index');
                    Route::get('/raporlar/{report}', [ReportController::class, 'show'])->name('reports.show');
                    Route::get('/raporlar/{report}/indir/{format}', [ReportController::class, 'download'])->middleware('throttle:20,1')->name('reports.download');
                });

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
