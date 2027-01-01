<?php

namespace App\Modules\Panel\Support;

use App\Modules\Core\Models\Employee;
use App\Modules\Panel\Http\Middleware\RequirePermission;

/**
 * İşletme paneli sol menüsü. Her bağlantı yalnızca izni olan personele görünür.
 * Rotası olmayan bağlantılar ilgili aşamada dolacak yer tutuculardır ("Yakında").
 */
class PanelMenu
{
    /**
     * @return list<array{label: string, items: list<array{label: string, route: string|null, active: string|null}>}>
     */
    public static function for(Employee $employee): array
    {
        $sections = [
            ['label' => '', 'items' => [
                ['label' => 'Genel bakış', 'route' => 'panel.dashboard', 'active' => 'panel.dashboard', 'permissions' => []],
            ]],
            ['label' => 'İşlemler', 'items' => [
                ['label' => 'Müşteriler', 'route' => 'panel.customers.index', 'active' => 'panel.customers.*', 'permissions' => ['musteri.goruntule']],
                ['label' => 'Araçlar', 'route' => 'panel.vehicles.index', 'active' => 'panel.vehicles.*', 'permissions' => ['arac.goruntule']],
                ['label' => 'Servis', 'route' => 'panel.services.index', 'active' => 'panel.services.*', 'permissions' => ['servis.goruntule', 'servis.atanan']],
                ['label' => 'Randevular', 'route' => 'panel.appointments.index', 'active' => 'panel.appointments.*', 'permissions' => ['randevu.goruntule']],
                ['label' => 'Stok', 'route' => 'panel.stock.products.index', 'active' => 'panel.stock.*', 'permissions' => ['stok.goruntule']],
                ['label' => 'Cari ve kasa', 'route' => 'panel.accounting.index', 'active' => 'panel.accounting.*', 'permissions' => ['cari.goruntule']],
                ['label' => 'Raporlar', 'route' => 'panel.reports.index', 'active' => 'panel.reports.*', 'permissions' => ['rapor.servis', 'rapor.finans', 'rapor.stok']],
            ]],
            ['label' => 'Tanımlar', 'items' => [
                ['label' => 'Araç markaları', 'route' => 'panel.brands.index', 'active' => 'panel.brands.*', 'permissions' => ['arac.yonet']],
                ['label' => 'İşçilik tanımları', 'route' => 'panel.labor.index', 'active' => 'panel.labor.*', 'permissions' => ['servis.yonet']],
            ]],
            ['label' => 'Yönetim', 'items' => [
                ['label' => 'Personel', 'route' => 'panel.staff.index', 'active' => 'panel.staff.*', 'permissions' => ['personel.yonet']],
                ['label' => 'Roller', 'route' => 'panel.roles.index', 'active' => 'panel.roles.*', 'permissions' => ['personel.yonet']],
                ['label' => 'Şubeler', 'route' => 'panel.branches.index', 'active' => 'panel.branches.*', 'permissions' => ['personel.yonet']],
                ['label' => 'Ayarlar', 'route' => 'panel.settings.edit', 'active' => 'panel.settings.*', 'permissions' => ['ayar.yonet']],
            ]],
        ];

        $result = [];

        foreach ($sections as $section) {
            $items = [];

            foreach ($section['items'] as $item) {
                if ($item['permissions'] === [] || RequirePermission::allows($employee, $item['permissions'])) {
                    $items[] = ['label' => $item['label'], 'route' => $item['route'], 'active' => $item['active']];
                }
            }

            if ($items !== []) {
                $result[] = ['label' => $section['label'], 'items' => $items];
            }
        }

        return $result;
    }
}
