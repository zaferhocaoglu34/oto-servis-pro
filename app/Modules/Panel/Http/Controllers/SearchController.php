<?php

namespace App\Modules\Panel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Employee;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\CustomerSearch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Support\ProductSearch;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Support\ServiceSearch;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Support\VehicleSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Üst çubuktaki genel arama: plaka, müşteri adı/ünvanı, telefon, müşteri no, TCKN, şasi no, servis takip no;
 * stok yetkisiyle stok kodu, barkod, OEM no ve ürün adı (Aşama 7).
 * Sonuçlar kullanıcının izinlerine göre süzülür; yalnız bu işletmenin veritabanında aranır.
 */
class SearchController extends Controller
{
    private const LIMIT = 10;

    public function __construct(
        private readonly CustomerSearch $customers,
        private readonly VehicleSearch $vehicles,
        private readonly ServiceSearch $services,
    ) {}

    public function __invoke(Request $request): View|JsonResponse
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $term = trim((string) ($validated['q'] ?? ''));
        // Yalnız rakamdan oluşan kısa arama servis takip numarasının sıra kısmıdır (örn. "7").
        $results = mb_strlen($term) >= 2 || ctype_digit($term) ? $this->results($request, $term) : ['customers' => collect(), 'vehicles' => collect(), 'services' => collect(), 'products' => collect()];

        if ($request->expectsJson()) {
            return response()->json([
                'customers' => $results['customers']->map(fn (Customer $c) => [
                    'label' => $c->display_name, 'detail' => trim($c->customer_no.' '.$c->phoneForDisplay()),
                    'url' => route('panel.customers.show', $c),
                ])->values(),
                'vehicles' => $results['vehicles']->map(fn (Vehicle $v) => [
                    'label' => $v->plateForDisplay(), 'detail' => trim($v->description().' · '.$v->customer?->display_name, ' ·'),
                    'url' => route('panel.vehicles.show', $v),
                ])->values(),
                'services' => $results['services']->map(fn (ServiceOrder $o) => [
                    'label' => $o->tracking_no, 'detail' => trim(($o->vehicle?->plateForDisplay() ?? '').' · '.$o->status->label(), ' ·'),
                    'url' => route('panel.services.show', $o),
                ])->values(),
                'products' => $results['products']->map(fn (Product $p) => [
                    'label' => $p->sku, 'detail' => $p->name, 'url' => route('panel.stock.products.show', $p),
                ])->values(),
            ]);
        }

        return view('panel.search', ['term' => $term] + $results);
    }

    /** @return array{customers: Collection<int, Customer>, vehicles: Collection<int, Vehicle>, services: Collection<int, ServiceOrder>, products: Collection<int, Product>} */
    private function results(Request $request, string $term): array
    {
        /** @var Employee $employee */
        $employee = $request->attributes->get('employee');

        // Tek haneli rakam yalnız servis takip numarasında aranır.
        $broad = mb_strlen($term) >= 2;

        $customers = $broad && RequirePermission::allows($employee, ['musteri.goruntule'])
            ? $this->customers->query($term)->orderBy('display_name')->limit(self::LIMIT)->get()
            : collect();

        $vehicles = $broad && RequirePermission::allows($employee, ['arac.goruntule'])
            ? $this->vehicles->query($term)->with(['customer:id,display_name', 'brand:id,name', 'vehicleModel:id,name'])->orderBy('plate')->limit(self::LIMIT)->get()
            : collect();

        $services = RequirePermission::allows($employee, ['servis.goruntule', 'servis.atanan'])
            ? $this->services->query($term, $employee)->with('vehicle:id,plate')->latest('id')->limit(self::LIMIT)->get()
            : collect();

        $products = $broad && RequirePermission::allows($employee, ['stok.goruntule'])
            ? ProductSearch::query($term)->orderBy('name')->limit(self::LIMIT)->get()
            : collect();

        return ['customers' => $customers, 'vehicles' => $vehicles, 'services' => $services, 'products' => $products];
    }
}
