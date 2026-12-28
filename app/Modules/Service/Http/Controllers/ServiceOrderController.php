<?php

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\CashAccount;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Support\PaymentService;
use App\Modules\Appointment\Enums\AppointmentStatus;
use App\Modules\Appointment\Models\Appointment;
use App\Modules\Core\Enums\DocumentCategory;
use App\Modules\Core\Enums\EmployeeStatus;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\TenantDocuments;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Customer\Http\CustomerInput;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Panel\Support\PanelAccess;
use App\Modules\Service\Enums\ApprovalChannel;
use App\Modules\Service\Enums\ApprovalStatus;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\LineType;
use App\Modules\Service\Enums\ServicePriority;
use App\Modules\Service\Enums\ServiceStatus;
use App\Modules\Service\Models\LaborDefinition;
use App\Modules\Service\Models\ServiceInspection;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Support\ServiceIntake;
use App\Modules\Service\Support\ServicePermissions;
use App\Modules\Service\Support\ServicePricing;
use App\Modules\Service\Support\ServiceRevisions;
use App\Modules\Service\Support\ServiceSearch;
use App\Modules\Service\Support\ServiceStateMachine;
use App\Modules\Service\Support\ServiceTracking;
use App\Modules\Service\Support\TrackingPage;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vehicle\Enums\FuelType;
use App\Modules\Vehicle\Http\VehicleInput;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Models\VehicleBrand;
use App\Modules\Vehicle\Support\PlateNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Servis listesi (durum panosu ve tablo), kabul ekranı, servis detayı, düzenleme ve durum geçişleri.
 * Servise erişim: servis.goruntule (hepsi) veya servis.atanan (yalnız atanan); şube kısıtı ServiceOrder::visibleTo.
 */
class ServiceOrderController extends Controller
{
    public function __construct(
        private readonly ServiceIntake $intake,
        private readonly ServiceStateMachine $machine,
        private readonly ServiceSearch $search,
        private readonly TenantDocuments $documents,
        private readonly TenantSettings $settings,
        private readonly ServiceRevisions $revisions,
        private readonly ServicePricing $pricing,
        private readonly ServiceTracking $tracking,
        private readonly TrackingPage $trackingPage,
    ) {}

    public function index(Request $request): View
    {
        $employee = $this->actor($request);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
            'durum' => ['nullable', Rule::enum(ServiceStatus::class)],
            'gorunum' => ['nullable', Rule::in(['pano', 'tablo'])],
            'kapali' => ['nullable', 'boolean'],
        ]);
        $view = $filters['gorunum'] ?? 'pano';

        $query = $this->search->query((string) ($filters['q'] ?? ''), $employee)
            ->with(['vehicle', 'vehicle.brand:id,name', 'vehicle.vehicleModel:id,name', 'customer:id,display_name', 'advisor:id,first_name,last_name', 'branch:id,name']);

        if (isset($filters['durum'])) {
            $query->where('status', $filters['durum']);
        } elseif ($view === 'pano' || ! $request->boolean('kapali')) {
            $query->whereIn('status', array_map(fn (ServiceStatus $s) => $s->value, ServiceStatus::open()));
        }

        if ($view === 'pano') {
            $orders = $query->orderBy('received_at')->limit(500)->get();

            return view('panel.services.index', [
                'view' => 'pano',
                'filters' => $filters,
                'columns' => collect(ServiceStatus::open())->mapWithKeys(fn (ServiceStatus $s) => [$s->value => $orders->where('status', $s)->values()]),
            ]);
        }

        return view('panel.services.index', [
            'view' => 'tablo',
            'filters' => $filters,
            'orders' => $query->orderByDesc('received_at')->paginate(25)->withQueryString(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $appointment = null;

        if ($request->filled('randevu')) {
            $appointment = Appointment::query()->with('vehicle.customer')->findOrFail((int) $request->query('randevu'));

            /** @var Employee $employee */
            $employee = $request->attributes->get('employee');
            abort_unless(PanelAccess::seesAllBranches($employee) || $employee->branches()->whereKey($appointment->branch_id)->exists(), 404);

            if ($appointment->status !== AppointmentStatus::Scheduled) {
                return redirect()->route('panel.appointments.index')->with('warning', 'Bu randevu zaten servise dönüştürülmüş veya kapanmış.');
            }
        }

        return view('panel.services.create', $this->formOptions() + [
            'appointment' => $appointment,
            'prefillVehicle' => $appointment !== null && $appointment->vehicle_id !== null
                ? $appointment->vehicle
                : ($request->filled('arac') ? Vehicle::query()->with('customer')->where('uuid', (string) $request->query('arac'))->first() : null),
            'signatureRequired' => $this->settings->bool(TenantSettings::SERVICE_SIGNATURE_REQUIRED),
        ]);
    }

    /** Kabul ekranında plaka yazılınca araç, sahibi, son km ve açık/son servis bilgisi. */
    public function lookupVehicle(Request $request): JsonResponse
    {
        $plate = PlateNumber::normalize((string) $request->validate(['plaka' => ['required', 'string', 'min:2', 'max:20']])['plaka']);
        $vehicle = Vehicle::query()->with(['customer:id,uuid,customer_no,display_name,phone', 'brand:id,name', 'vehicleModel:id,name'])->where('plate', $plate)->first();

        if ($vehicle === null) {
            return response()->json(['found' => false, 'plate' => PlateNumber::format($plate)]);
        }

        $services = ServiceOrder::query()->where('vehicle_id', $vehicle->id)->orderByDesc('id')->limit(5)->get(['id', 'uuid', 'tracking_no', 'status', 'received_at']);

        return response()->json([
            'found' => true,
            'vehicle' => [
                'id' => $vehicle->id,
                'plate' => $vehicle->plateForDisplay(),
                'description' => $vehicle->description(),
                'current_km' => $vehicle->current_km,
            ],
            'customer' => $vehicle->customer === null ? null : [
                'label' => $vehicle->customer->display_name.' · '.$vehicle->customer->customer_no,
                'phone' => $vehicle->customer->phoneForDisplay(),
            ],
            'open_services' => $services->filter(fn (ServiceOrder $s) => ! $s->status->isClosed())->map(fn (ServiceOrder $s) => $s->tracking_no)->values(),
            'last_service' => $services->first() === null ? null : [
                'tracking_no' => $services->first()->tracking_no,
                'status' => $services->first()->status->label(),
                'date' => $services->first()->received_at->timezone('Europe/Istanbul')->format('d.m.Y'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $employee = $this->actor($request);
        $branch = $request->attributes->get('branch');

        if (! $branch instanceof Branch) {
            return back()->withInput()->withErrors(['form' => 'Servis açmak için üst çubuktan bir şube seçin.']);
        }

        $data = $this->validateIntake($request);

        try {
            $order = $this->intake->open($data, $branch, $employee);
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        // Dosyalar veritabanı kaydı kesinleştikten sonra yazılır; biri başarısız olursa servis yine açılmıştır.
        $warnings = $this->storeIntakeFiles($request, $order, $employee);

        return redirect()->route('panel.services.show', $order)
            ->with('status', "Servis kaydı açıldı: {$order->tracking_no}.")
            ->with('warning', $warnings === [] ? null : implode(' ', $warnings));
    }

    public function show(Request $request, ServiceOrder $order): View
    {
        $employee = $this->actor($request);
        $this->assertVisible($order, $employee);

        $order->load([
            'vehicle.brand', 'vehicle.vehicleModel', 'customer', 'branch', 'advisor', 'appointment', 'trackingLink',
            'items.technician', 'items.laborDefinition', 'items.product', 'items.warehouse', 'history.employee', 'inspection', 'approvals.recorder',
            'documents' => fn ($q) => $q->where('category', '!=', DocumentCategory::Signature->value),
        ]);

        $seesPrices = ServicePermissions::seesPrices($employee);
        $collects = $seesPrices && RequirePermission::allows($employee, ['cari.tahsilat']);
        $signature = $order->inspection?->signature_document_id !== null ? $order->inspection->signature : null;

        return view('panel.services.show', [
            'order' => $order,
            'tracking' => ServicePermissions::manages($employee) ? $this->trackingPanel($order) : null,
            'manages' => ServicePermissions::manages($employee),
            'works' => ServicePermissions::works($employee),
            'transitions' => ServicePermissions::availableTransitions($employee, $order),
            'technicians' => $this->technicians(),
            'laborDefinitions' => LaborDefinition::query()->where('is_active', true)->with('category')->orderBy('name')->get(),
            'documentLinks' => $order->documents->mapWithKeys(fn ($d) => [$d->id => $this->documents->temporaryUrl($d)]),
            'signatureUrl' => $signature !== null ? $this->documents->temporaryUrl($signature) : null,
            'pendingApproval' => $order->approvals->firstWhere('status', ApprovalStatus::Pending),
            'draftCount' => $order->items->where('status', LineStatus::Draft)->count(),
            'damageZones' => ServiceIntake::DAMAGE_ZONES,
            'damageTypes' => ServiceIntake::DAMAGE_TYPES,
            'lineTypes' => LineType::cases(),
            'channels' => ApprovalChannel::cases(),
            'seesPrices' => $seesPrices,
            'mayDiscount' => ServicePermissions::manages($employee) && RequirePermission::allows($employee, ['servis.indirim']),
            'closes' => ServicePermissions::closes($employee),
            'revises' => ServicePermissions::revises($employee),
            'discountLimit' => $this->settings->get(TenantSettings::DISCOUNT_LIMIT, TenantSettings::DISCOUNT_LIMIT_DEFAULT),
            'draftTotal' => $seesPrices ? $this->pricing->draftTotal($order) : null,
            'paid' => $seesPrices ? PaymentService::paidFor($order->id) : null,
            'payments' => $seesPrices ? Payment::query()->where('service_order_id', $order->id)->orderBy('id')->get() : collect(),
            'account' => CurrentAccount::query()->where('customer_id', $order->customer_id)->first(),
            'collects' => $collects,
            'cashAccounts' => $collects ? CashAccount::query()->where('is_active', true)->visibleTo($employee)->inMenuOrder()->get() : collect(),
        ]);
    }

    public function edit(Request $request, ServiceOrder $order): View|RedirectResponse
    {
        $this->assertVisible($order, $this->actor($request));

        if ($order->status->isClosed()) {
            return redirect()->route('panel.services.show', $order)->with('warning', 'Teslim edilmiş veya iptal edilmiş servis düzenlenemez.');
        }

        return view('panel.services.edit', $this->formOptions() + ['order' => $order]);
    }

    public function update(Request $request, ServiceOrder $order): RedirectResponse
    {
        $employee = $this->actor($request);
        $this->assertVisible($order, $employee);

        $data = $request->validate([
            'complaint' => ['required', 'string', 'max:5000'],
            'diagnosis' => ['nullable', 'string', 'max:5000'],
            'internal_note' => ['nullable', 'string', 'max:5000'],
            'priority' => ['required', Rule::enum(ServicePriority::class)],
            'advisor_id' => ['nullable', 'integer', Rule::exists('tenant.employees', 'id')->whereNull('deleted_at')],
            'promised_at' => ['nullable', 'date'],
            'lock_version' => ['required', 'integer'],
        ], [], ['complaint' => 'şikayet', 'diagnosis' => 'arıza tespiti', 'promised_at' => 'tahmini teslim']);

        try {
            $this->intake->update($order, $data, $employee, $this->machine, (int) $data['lock_version']);
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return redirect()->route('panel.services.show', $order)->with('status', 'Servis bilgileri güncellendi.');
    }

    public function transition(Request $request, ServiceOrder $order): RedirectResponse
    {
        $employee = $this->actor($request);
        $this->assertVisible($order, $employee);

        $data = $request->validate([
            'to' => ['required', Rule::enum(ServiceStatus::class)],
            'lock_version' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'required_if:to,cancelled', 'string', 'max:255'],
            'confirm_zero_price' => ['nullable', 'boolean'],
            'expected_total' => ['nullable', 'decimal:0,2'],
            'collection_amount' => ['nullable', 'string', 'max:20'],
            'collection_cash_account_id' => ['nullable', 'required_with:collection_amount', 'integer'],
            'collection_key' => ['nullable', 'required_with:collection_amount', 'uuid'],
            'delivered_to_name' => ['nullable', 'required_if:to,delivered', 'string', 'max:150'],
            'delivery_km' => ['nullable', 'required_if:to,delivered', 'integer', 'min:0', 'max:3000000'],
            'confirm_km_rollback' => ['nullable', 'boolean'],
        ], [
            'reason.required_if' => 'İptal nedenini yazın.',
            'delivered_to_name.required_if' => 'Aracı teslim alan kişinin adını yazın.',
            'delivery_km.required_if' => 'Teslim kilometresini yazın.',
            'collection_cash_account_id.required_with' => 'Tahsilatın yazılacağı hesabı seçin.',
        ], ['delivery_km' => 'teslim kilometresi', 'delivered_to_name' => 'teslim alan kişi']);

        $to = ServiceStatus::from($data['to']);

        try {
            $this->machine->transition($order, $to, $employee, (int) $data['lock_version'], $data);
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field === 'form' ? 'service' : $e->field => $e->getMessage()])->with('transition_to', $to->value);
        }

        return redirect()->route('panel.services.show', $order)->with('status', "Servis durumu: {$to->label()}.")->with('warning', $this->cashWarning($data['collection_key'] ?? null));
    }

    /** Fiyatlandırma öncesinden "Teslime hazır" bekleyen servisi kapatır (Aşama 8). */
    public function close(Request $request, ServiceOrder $order): RedirectResponse
    {
        $data = $this->closingInput($request);

        return $this->runRevision($request, $order, fn (Employee $e) => $this->revisions->closeWaiting($order, $data, $e, (int) $data['lock_version']), 'Servis kapatıldı; tutar müşterinin carisine yazıldı.');
    }

    public function startRevision(Request $request, ServiceOrder $order): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255'], 'lock_version' => ['required', 'integer']], [], ['reason' => 'revizyon gerekçesi']);

        return $this->runRevision($request, $order, fn (Employee $e) => $this->revisions->start($order, $data['reason'], $e, (int) $data['lock_version']), 'Revizyon başladı. Değişiklikleri yapıp revizyonu tamamlayın.');
    }

    public function completeRevision(Request $request, ServiceOrder $order): RedirectResponse
    {
        $data = $this->closingInput($request);

        return $this->runRevision($request, $order, fn (Employee $e) => $this->revisions->complete($order, $data, $e, (int) $data['lock_version']), 'Revizyon tamamlandı.');
    }

    /** Fiyatlı servis dökümü (yazdırılabilir, mali belge değildir). */
    public function statement(Request $request, ServiceOrder $order): View
    {
        $this->assertVisible($order, $this->actor($request));
        $order->load(['vehicle.brand', 'vehicle.vehicleModel', 'customer', 'branch', 'items' => fn ($q) => $q->where('status', '!=', LineStatus::Cancelled->value), 'items.product.unit']);

        return view('panel.services.statement', ['order' => $order, 'paid' => PaymentService::paidFor($order->id)]);
    }

    /**
     * Servis ekranındaki "Müşteri takibi" kutusu. WhatsApp bağlantısı mesaj göndermez; danışmanın kendi
     * WhatsApp'ını hazır metinle açar ve yalnız bildirim izni olan müşteride verilir.
     *
     * @return array{state: string, url: string|null, whatsapp: string|null, expires_at: Carbon|null, page_open: bool}
     */
    private function trackingPanel(ServiceOrder $order): array
    {
        $link = $order->trackingLink;
        $state = match (true) {
            ServiceTracking::isExpired($order) => 'expired',
            $link === null => 'missing',
            $link->revoked_at !== null => 'revoked',
            default => 'open',
        };
        $url = $link !== null && $state === 'open' ? $this->tracking->url($link) : null;
        $customer = $order->customer;
        $phone = $customer !== null && $customer->notification_consent ? preg_replace('/\D+/', '', (string) $customer->phone) : '';

        return [
            'state' => $state,
            'url' => $url,
            'whatsapp' => $url === null || $phone === '' ? null : 'https://wa.me/'.$phone.'?text='.rawurlencode(
                "Merhaba, {$order->vehicle?->plateForDisplay()} plakalı aracınızın servis takip numarası {$order->tracking_no}. Durumu buradan izleyebilirsiniz: {$url}"
            ),
            'expires_at' => ServiceTracking::expiresAt($order),
            'page_open' => $this->trackingPage->isOpen(),
        ];
    }

    /** @return array<string, mixed> */
    private function closingInput(Request $request): array
    {
        return $request->validate([
            'lock_version' => ['required', 'integer'],
            'confirm_zero_price' => ['nullable', 'boolean'],
            'expected_total' => ['nullable', 'decimal:0,2'],
        ]);
    }

    /** @param  callable(Employee): void  $action */
    private function runRevision(Request $request, ServiceOrder $order, callable $action, string $message): RedirectResponse
    {
        $employee = $this->actor($request);
        $this->assertVisible($order, $employee);

        try {
            $action($employee);
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field === 'form' ? 'service' : $e->field => $e->getMessage()]);
        }

        return redirect()->route('panel.services.show', $order)->with('status', $message);
    }

    private function cashWarning(?string $key): ?string
    {
        $payment = $key === null ? null : Payment::query()->where('idempotency_key', $key)->first();

        return $payment === null ? null : app(PaymentService::class)->cashWarning($payment);
    }

    public function diagnosis(Request $request, ServiceOrder $order): RedirectResponse
    {
        $employee = $this->actor($request);
        $this->assertVisible($order, $employee);
        $text = (string) $request->validate(['diagnosis' => ['required', 'string', 'max:5000']], [], ['diagnosis' => 'arıza tespiti'])['diagnosis'];

        try {
            $this->intake->recordDiagnosis($order, $text, $employee, $this->machine);
        } catch (BusinessRuleViolation $e) {
            return back()->withErrors(['service' => $e->getMessage()]);
        }

        return back()->with('status', 'Arıza tespiti kaydedildi.');
    }

    /** Sade iş emri çıktısı. Atölyeye gittiği için tutar ve takip bağlantısı içermez. */
    public function print(Request $request, ServiceOrder $order): View
    {
        $this->assertVisible($order, $this->actor($request));
        $order->load(['vehicle.brand', 'vehicle.vehicleModel', 'customer', 'branch', 'advisor', 'items' => fn ($q) => $q->where('status', '!=', LineStatus::Cancelled->value), 'items.technician', 'inspection']);

        return view('panel.services.print', [
            'order' => $order,
            'damageZones' => ServiceIntake::DAMAGE_ZONES,
            'damageTypes' => ServiceIntake::DAMAGE_TYPES,
        ]);
    }

    /** @return array<string, mixed> */
    private function validateIntake(Request $request): array
    {
        $mode = (string) $request->input('vehicle_mode', 'existing');

        // Kabul ekranındaki hasar tablosu "bolge:tur" değerli onay kutularıyla gelir.
        if ($request->has('hasar') && ! $request->has('damage_marks')) {
            $request->merge(['damage_marks' => array_values(array_map(function (mixed $value): array {
                [$zone, $type] = array_pad(explode(':', is_string($value) ? $value : '', 2), 2, '');

                return ['zone' => $zone, 'type' => $type];
            }, (array) $request->input('hasar')))]);
        }

        $data = $request->validate([
            'vehicle_mode' => ['required', Rule::in(['existing', 'new_vehicle', 'new_both'])],
            'vehicle_id' => [$mode === 'existing' ? 'required' : 'nullable', 'integer', Rule::exists('tenant.vehicles', 'id')->whereNull('deleted_at')],
            'customer_id' => [$mode === 'new_vehicle' ? 'required' : 'nullable', 'integer', Rule::exists('tenant.customers', 'id')->whereNull('deleted_at')],
            'intake_km' => ['nullable', 'integer', 'min:0', 'max:3000000'],
            'confirm_km_rollback' => ['nullable', 'boolean'],
            'confirm_open_service' => ['nullable', 'boolean'],
            'complaint' => ['required', 'string', 'max:5000'],
            'priority' => ['required', Rule::enum(ServicePriority::class)],
            'advisor_id' => ['nullable', 'integer', Rule::exists('tenant.employees', 'id')->whereNull('deleted_at')],
            'promised_at' => ['nullable', 'date'],
            'fuel_level' => ['nullable', 'integer', 'min:0', 'max:8'],
            'damage_marks' => ['nullable', 'array', 'max:56'],
            'damage_marks.*.zone' => ['required', Rule::in(array_keys(ServiceIntake::DAMAGE_ZONES))],
            'damage_marks.*.type' => ['required', Rule::in(array_keys(ServiceIntake::DAMAGE_TYPES))],
            'items_left' => ['nullable', 'string', 'max:2000'],
            'appointment_id' => ['nullable', 'integer', Rule::exists('tenant.appointments', 'id')],
            'signature' => [$this->settings->bool(TenantSettings::SERVICE_SIGNATURE_REQUIRED) ? 'required' : 'nullable', 'string', 'max:3000000'],
            'photos' => ['nullable', 'array', 'max:20'],
            'photos.*' => ['file', 'max:'.(TenantDocuments::MAX_BYTES / 1024)],
        ], [
            'vehicle_id.required' => 'Plakayı arayıp aracı seçin veya yeni araç açın.',
            'damage_marks.*.zone.in' => 'Hasar bölgesi geçersiz.',
            'damage_marks.*.type.in' => 'Hasar türü geçersiz.',
            'signature.required' => 'Müşteri imzası bu işletmede zorunlu.',
        ], ['complaint' => 'şikayet', 'intake_km' => 'giriş kilometresi', 'promised_at' => 'tahmini teslim', 'customer_id' => 'müşteri']);

        if ($mode !== 'existing') {
            unset($data['vehicle_id']);
            $data['new_vehicle'] = VehicleInput::validate($request, 'new_vehicle.');
        }

        if ($mode === 'new_both') {
            unset($data['customer_id']);
            $data['new_customer'] = CustomerInput::validate($request, 'new_customer.');
        }

        $data['confirm_km_rollback'] = $request->boolean('confirm_km_rollback');
        $data['confirm_open_service'] = $request->boolean('confirm_open_service');

        return $data;
    }

    /** @return list<string> */
    private function storeIntakeFiles(Request $request, ServiceOrder $order, Employee $employee): array
    {
        $warnings = [];

        if ($request->filled('signature')) {
            try {
                DB::connection(TenantContext::CONNECTION)->transaction(function () use ($request, $order, $employee): void {
                    $document = $this->documents->storeSignature($order, (string) $request->input('signature'), $employee);
                    ServiceInspection::query()->where('service_order_id', $order->id)->update(['signature_document_id' => $document->id, 'signed_at' => now()]);
                });
            } catch (BusinessRuleViolation $e) {
                $warnings[] = $e->getMessage();
            }
        }

        foreach ((array) $request->file('photos', []) as $file) {
            try {
                $this->documents->storeUpload($order, $file, $employee);
            } catch (BusinessRuleViolation $e) {
                $warnings[] = $file->getClientOriginalName().': '.$e->getMessage();
            }
        }

        return $warnings;
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        $brands = VehicleBrand::query()->where('is_active', true)->with(['models' => fn ($q) => $q->where('is_active', true)->orderBy('name')])->orderBy('name')->get();

        return [
            'advisors' => Employee::query()->where('status', EmployeeStatus::Active->value)->orderBy('first_name')->get()->filter(fn (Employee $e) => ServicePermissions::manages($e))->values(),
            'priorities' => ServicePriority::cases(),
            'brands' => $brands,
            'modelsByBrand' => $brands->mapWithKeys(fn (VehicleBrand $b) => [$b->id => $b->models->pluck('name')->all()]),
            'fuelTypes' => FuelType::cases(),
            'damageZones' => ServiceIntake::DAMAGE_ZONES,
            'damageTypes' => ServiceIntake::DAMAGE_TYPES,
        ];
    }

    /** @return Collection<int, Employee> */
    private function technicians(): Collection
    {
        return Employee::query()->where('status', EmployeeStatus::Active->value)->orderBy('first_name')->get()
            ->filter(fn (Employee $e) => $e->is_technician || RequirePermission::allows($e, ['servis.atanan']))
            ->values();
    }

    private function assertVisible(ServiceOrder $order, Employee $employee): void
    {
        // Görmeye yetkisi olmayan personele kaydın varlığı da gösterilmez.
        abort_unless($order->isVisibleTo($employee), 404);
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }
}
