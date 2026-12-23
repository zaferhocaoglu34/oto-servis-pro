<?php

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Service\Enums\LineType;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use App\Modules\Service\Support\ServiceLines;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Servis satırları: ekleme, düzenleme, silme (taslak), iptal (onaylı) ve teknisyen ataması.
 */
class ServiceLineController extends Controller
{
    private const QUANTITY = ['required', 'regex:/^\d{1,9}([.,]\d{1,3})?$/', 'not_regex:/^0+([.,]0+)?$/'];

    public function __construct(private readonly ServiceLines $lines) {}

    public function store(Request $request, ServiceOrder $order): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        $data = $request->validate([
            'line_type' => ['required', Rule::enum(LineType::class)],
            'labor_definition_id' => ['nullable', 'integer', Rule::exists('tenant.labor_definitions', 'id')->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:255'],
            'quantity' => self::QUANTITY,
            'technician_id' => ['nullable', 'integer', Rule::exists('tenant.employees', 'id')->whereNull('deleted_at')],
        ], ['quantity.regex' => 'Miktar en fazla 3 ondalık basamaklı bir sayı olmalı.', 'quantity.not_regex' => 'Miktar sıfırdan büyük olmalı.'], ['description' => 'açıklama', 'quantity' => 'miktar']);

        $data['quantity'] = str_replace(',', '.', (string) $data['quantity']);

        return $this->run(fn () => $this->lines->add($order, $data, $employee), 'Satır eklendi.');
    }

    public function update(Request $request, ServiceOrder $order, ServiceOrderItem $line): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        $data = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'quantity' => self::QUANTITY,
            'technician_id' => ['nullable', 'integer', Rule::exists('tenant.employees', 'id')->whereNull('deleted_at')],
        ], ['quantity.regex' => 'Miktar en fazla 3 ondalık basamaklı bir sayı olmalı.', 'quantity.not_regex' => 'Miktar sıfırdan büyük olmalı.'], ['description' => 'açıklama', 'quantity' => 'miktar']);

        $data['quantity'] = str_replace(',', '.', (string) $data['quantity']);

        if (! $request->has('technician_id')) {
            unset($data['technician_id']);
        }

        return $this->run(fn () => $this->lines->update($line, $data, $employee), 'Satır güncellendi.');
    }

    public function assign(Request $request, ServiceOrder $order, ServiceOrderItem $line): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        $technicianId = $request->validate([
            'technician_id' => ['nullable', 'integer', Rule::exists('tenant.employees', 'id')->whereNull('deleted_at')],
        ])['technician_id'] ?? null;

        return $this->run(fn () => $this->lines->assign($line, $technicianId === null ? null : (int) $technicianId, $employee), 'Teknisyen ataması güncellendi.');
    }

    public function destroy(Request $request, ServiceOrder $order, ServiceOrderItem $line): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        return $this->run(fn () => $this->lines->delete($line, $employee), 'Satır silindi.');
    }

    public function cancel(Request $request, ServiceOrder $order, ServiceOrderItem $line): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        return $this->run(fn () => $this->lines->cancel($line, $employee), 'Satır iptal edildi.');
    }

    private function run(callable $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field === 'form' ? 'line' : $e->field => $e->getMessage()]);
        }

        return back()->with('status', $message);
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }
}
