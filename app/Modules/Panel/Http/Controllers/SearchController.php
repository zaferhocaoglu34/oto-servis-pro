<?php

namespace App\Modules\Panel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Employee;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\CustomerSearch;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Support\VehicleSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Üst çubuktaki genel arama: plaka, müşteri adı/ünvanı, telefon, müşteri no, TCKN, şasi no.
 * Sonuçlar kullanıcının izinlerine göre süzülür; yalnız bu işletmenin veritabanında aranır.
 */
class SearchController extends Controller
{
    private const LIMIT = 10;

    public function __construct(
        private readonly CustomerSearch $customers,
        private readonly VehicleSearch $vehicles,
    ) {}

    public function __invoke(Request $request): View|JsonResponse
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $term = trim((string) ($validated['q'] ?? ''));
        $results = mb_strlen($term) >= 2 ? $this->results($request, $term) : ['customers' => collect(), 'vehicles' => collect()];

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
            ]);
        }

        return view('panel.search', ['term' => $term] + $results);
    }

    /** @return array{customers: Collection<int, Customer>, vehicles: Collection<int, Vehicle>} */
    private function results(Request $request, string $term): array
    {
        /** @var Employee $employee */
        $employee = $request->attributes->get('employee');

        $customers = RequirePermission::allows($employee, ['musteri.goruntule'])
            ? $this->customers->query($term)->orderBy('display_name')->limit(self::LIMIT)->get()
            : collect();

        $vehicles = RequirePermission::allows($employee, ['arac.goruntule'])
            ? $this->vehicles->query($term)->with(['customer:id,display_name', 'brand:id,name', 'vehicleModel:id,name'])->orderBy('plate')->limit(self::LIMIT)->get()
            : collect();

        return ['customers' => $customers, 'vehicles' => $vehicles];
    }
}
