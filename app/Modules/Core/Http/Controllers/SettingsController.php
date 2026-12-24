<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\TenantSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * İşletme ayarları: güvenlik ve personel girişi (Aşama 4), servis kabulü (Aşama 6), eksi stok izni (Aşama 7).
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
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Employee $employee */
        $employee = $request->attributes->get('employee');
        $old = [];
        $new = [];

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
