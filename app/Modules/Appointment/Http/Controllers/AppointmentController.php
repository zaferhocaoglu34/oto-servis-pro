<?php

namespace App\Modules\Appointment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointment\Enums\AppointmentStatus;
use App\Modules\Appointment\Models\Appointment;
use App\Modules\Appointment\Support\AppointmentService;
use App\Modules\Core\Enums\EmployeeStatus;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Customer\Support\PhoneNumber;
use App\Modules\Panel\Support\PanelAccess;
use App\Modules\Vehicle\Models\Vehicle;
use App\Modules\Vehicle\Support\PlateNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Randevu takvimi (gün ve hafta), ekleme, düzenleme, iptal / gelmedi. Personel yalnız bağlı olduğu
 * şubelerin randevularını görür; sahip ve yönetici hepsini.
 */
class AppointmentController extends Controller
{
    private const TZ = 'Europe/Istanbul';

    public function __construct(private readonly AppointmentService $appointments) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'tarih' => ['nullable', 'date_format:Y-m-d'],
            'gorunum' => ['nullable', Rule::in(['gun', 'hafta'])],
        ]);
        $view = $filters['gorunum'] ?? 'hafta';
        $day = Carbon::parse($filters['tarih'] ?? now(self::TZ)->toDateString(), self::TZ)->startOfDay();
        $start = $view === 'hafta' ? $day->copy()->startOfWeek(Carbon::MONDAY) : $day->copy();
        $end = $view === 'hafta' ? $start->copy()->addDays(7) : $start->copy()->addDay();

        $appointments = $this->visible($this->actor($request))
            ->with(['vehicle:id,uuid,plate', 'customer:id,display_name', 'assignee:id,first_name,last_name', 'serviceOrder:id,uuid,tracking_no', 'branch:id,name'])
            ->where('starts_at', '>=', $start->copy()->utc())
            ->where('starts_at', '<', $end->copy()->utc())
            ->orderBy('starts_at')
            ->get();

        return view('panel.appointments.index', [
            'view' => $view,
            'day' => $day,
            'start' => $start,
            'days' => collect(range(0, $view === 'hafta' ? 6 : 0))->map(fn (int $i) => $start->copy()->addDays($i)),
            'byDay' => $appointments->groupBy(fn (Appointment $a) => $a->starts_at->timezone(self::TZ)->toDateString()),
        ]);
    }

    public function create(Request $request): View
    {
        $vehicle = $request->filled('arac') ? Vehicle::query()->with('customer')->where('uuid', (string) $request->query('arac'))->first() : null;

        return view('panel.appointments.form', $this->options() + ['appointment' => null, 'vehicle' => $vehicle]);
    }

    public function store(Request $request): RedirectResponse
    {
        $branch = $request->attributes->get('branch');

        if (! $branch instanceof Branch) {
            return back()->withInput()->withErrors(['form' => 'Randevu için üst çubuktan bir şube seçin.']);
        }

        $data = $this->validated($request);

        try {
            $appointment = $this->appointments->create($data, $branch, $this->actor($request));
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return redirect()->route('panel.appointments.index', ['tarih' => $appointment->starts_at->timezone(self::TZ)->toDateString()])
            ->with('status', 'Randevu kaydedildi: '.$appointment->starts_at->timezone(self::TZ)->format('d.m.Y H:i').'.');
    }

    public function edit(Request $request, Appointment $appointment): View
    {
        $this->assertVisible($appointment, $this->actor($request));
        $appointment->load('vehicle.customer');

        return view('panel.appointments.form', $this->options() + ['appointment' => $appointment, 'vehicle' => $appointment->vehicle]);
    }

    public function update(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->assertVisible($appointment, $this->actor($request));
        $data = $this->validated($request);

        try {
            $this->appointments->update($appointment, $data, $this->actor($request));
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return redirect()->route('panel.appointments.index', ['tarih' => Carbon::parse((string) $data['starts_at'], self::TZ)->toDateString()])
            ->with('status', 'Randevu güncellendi.');
    }

    public function status(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->assertVisible($appointment, $this->actor($request));
        $status = $request->validate(['status' => ['required', Rule::in([AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])]])['status'];

        try {
            $this->appointments->setStatus($appointment, AppointmentStatus::from($status), $this->actor($request));
        } catch (BusinessRuleViolation $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return back()->with('status', 'Randevu: '.AppointmentStatus::from($status)->label().'.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'plate' => ['nullable', 'string', 'max:20'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'contact_phone' => ['nullable', 'string', 'max:25'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:600'],
            'requested_work' => ['nullable', 'string', 'max:2000'],
            'assigned_employee_id' => ['nullable', 'integer', Rule::exists('tenant.employees', 'id')->whereNull('deleted_at')],
        ], [], ['plate' => 'plaka', 'contact_name' => 'iletişim adı', 'starts_at' => 'randevu zamanı', 'duration_minutes' => 'süre']);

        $plate = PlateNumber::normalize($data['plate'] ?? '');

        if ($plate !== '') {
            $vehicle = Vehicle::query()->where('plate', $plate)->first();

            if ($vehicle === null) {
                throw ValidationException::withMessages(['plate' => 'Bu plaka kayıtlı değil. Kayıtsız araç için plakayı boş bırakıp iletişim bilgilerini yazın.']);
            }

            $data['vehicle_id'] = $vehicle->id;
        }

        $data['contact_phone'] = PhoneNumber::normalize($data['contact_phone'] ?? null);

        return $data;
    }

    /** @return Builder<Appointment> */
    private function visible(Employee $employee): Builder
    {
        $query = Appointment::query();

        if (! PanelAccess::seesAllBranches($employee)) {
            $query->whereIn('branch_id', $employee->branches()->pluck('branches.id'));
        }

        return $query;
    }

    private function assertVisible(Appointment $appointment, Employee $employee): void
    {
        abort_unless($this->visible($employee)->whereKey($appointment->id)->exists(), 404);
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'employees' => Employee::query()->where('status', EmployeeStatus::Active->value)->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
        ];
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }
}
