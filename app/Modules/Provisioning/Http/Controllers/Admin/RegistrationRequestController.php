<?php

namespace App\Modules\Provisioning\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Enums\RegistrationStatus;
use App\Modules\Platform\Models\RegistrationRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Süper admin: self-service kayıt talepleri listesi (yalnızca görüntüleme).
 */
class RegistrationRequestController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(RegistrationStatus::class)],
        ]);

        $requests = RegistrationRequest::query()
            ->with('tenant')
            ->when($filters['q'] ?? null, function ($query, string $term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn ($q) => $q->where('business_name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('requested_subdomain', 'like', $like));
            })
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.registrations.index', [
            'requests' => $requests,
            'filters' => $filters,
            'statuses' => RegistrationStatus::cases(),
        ]);
    }
}
