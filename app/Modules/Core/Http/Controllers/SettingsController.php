<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Inventory\Support\Quantity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * İşletme ayarları: güvenlik ve personel girişi (Aşama 4), servis kabulü (Aşama 6), eksi stok izni (Aşama 7),
 * danışman indirim sınırı (Aşama 8).
 * Diğer ayarlar ilgili modüllerle gelir.
 */
class SettingsController extends Controller
{
    private const KEYS = [TenantSettings::REQUIRE_TWO_FACTOR, TenantSettings::TECHNICIAN_LOGIN, TenantSettings::SERVICE_SIGNATURE_REQUIRED, TenantSettings::NEGATIVE_STOCK_ALLOWED];

    public function __construct(
        private readonly TenantSettings $settings,
        private readonly ActivityLogger $activity,
    ) {}

    public function edit(): View
    {
        return view('panel.settings.edit', [
            'requireTwoFactor' => $this->settings->bool(TenantSettings::REQUIRE_TWO_FACTOR),
            'technicianLogin' => $this->settings->bool(TenantSettings::TECHNICIAN_LOGIN),
            'signatureRequired' => $this->settings->bool(TenantSettings::SERVICE_SIGNATURE_REQUIRED),
            'negativeStock' => $this->settings->bool(TenantSettings::NEGATIVE_STOCK_ALLOWED),
            'discountLimit' => (string) $this->settings->get(TenantSettings::DISCOUNT_LIMIT, TenantSettings::DISCOUNT_LIMIT_DEFAULT),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Employee $employee */
        $employee = $request->attributes->get('employee');
        $old = [];
        $new = [];
        $limit = $request->validate(['servis_indirim_siniri' => ['nullable', 'string', 'max:6']])['servis_indirim_siniri'] ?? null;

        if ($limit !== null) {
            try {
                $limit = Quantity::money($limit, 'servis_indirim_siniri');
            } catch (BusinessRuleViolation $e) {
                throw $e->toValidationException();
            }

            if (Decimal::cmp($limit, '100') > 0) {
                throw ValidationException::withMessages(['servis_indirim_siniri' => "İndirim sınırı 100'den büyük olamaz."]);
            }

            $old[TenantSettings::DISCOUNT_LIMIT] = Decimal::round((string) $this->settings->get(TenantSettings::DISCOUNT_LIMIT, TenantSettings::DISCOUNT_LIMIT_DEFAULT), 2);
            $new[TenantSettings::DISCOUNT_LIMIT] = $limit;
            $this->settings->set(TenantSettings::DISCOUNT_LIMIT, $limit, SettingType::Decimal, $employee->id);
        }

        foreach (self::KEYS as $key) {
            $old[$key] = $this->settings->bool($key);
            $new[$key] = $request->boolean(str_replace('.', '_', $key));
            $this->settings->set($key, $new[$key], SettingType::Boolean, $employee->id);
        }

        if ($old !== $new) {
            $this->activity->log('settings.updated', null, $old, $new);
        }

        return back()->with('status', 'Ayarlar kaydedildi.');
    }
}
