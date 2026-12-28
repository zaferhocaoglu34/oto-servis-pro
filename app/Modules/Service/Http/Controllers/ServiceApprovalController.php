<?php

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Service\Enums\ApprovalChannel;
use App\Modules\Service\Models\ServiceApproval;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Support\ServiceApprovals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Müşteri onayı isteme ve yanıtını kaydetme (servis.yonet). */
class ServiceApprovalController extends Controller
{
    public function __construct(private readonly ServiceApprovals $approvals) {}

    public function store(Request $request, ServiceOrder $order): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        $data = $request->validate([
            'description' => ['required', 'string', 'max:500'],
            'channel' => ['required', Rule::enum(ApprovalChannel::class)],
            'lock_version' => ['required', 'integer'],
        ], [], ['description' => 'açıklama', 'channel' => 'kanal']);

        try {
            $this->approvals->request($order, $data['description'], ApprovalChannel::from($data['channel']), $employee, (int) $data['lock_version']);
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('status', 'Müşteri onayı istendi; servis "Müşteri onayı bekleniyor" durumunda.');
    }

    public function respond(Request $request, ServiceOrder $order, ServiceApproval $approval): RedirectResponse
    {
        $employee = $this->actor($request);
        abort_unless($order->isVisibleTo($employee), 404);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:500'],
            'confirm_amount' => ['nullable', 'boolean'],
        ]);

        try {
            $this->approvals->respond($approval, $data['decision'] === 'approved', $data['note'] ?? null, $employee, $request->boolean('confirm_amount'));
        } catch (BusinessRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field === 'confirm_amount' ? $e->field : 'approval' => $e->getMessage()]);
        }

        return back()->with('status', $data['decision'] === 'approved' ? 'Müşteri onayı kaydedildi; satırlar kesinleşti.' : 'Müşterinin reddi kaydedildi.');
    }

    private function actor(Request $request): Employee
    {
        /** @var Employee */
        return $request->attributes->get('employee');
    }
}
