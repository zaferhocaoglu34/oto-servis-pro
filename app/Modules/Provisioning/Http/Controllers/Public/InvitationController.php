<?php

namespace App\Modules\Provisioning\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Models\UserTenantMembership;
use App\Modules\Platform\Support\AuditLogger;
use App\Modules\Provisioning\Support\OwnerInvitation;
use App\Modules\Tenancy\Http\Middleware\IdentifyTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Davet bağlantısı (işletme sahibi ve personel; işletmenin alt alan adında).
 *
 * Yeni hesap parolasını burada belirler. Parolası olan (doğrulanmış) hesap daveti mevcut
 * parolasıyla kabul eder; parolası değişmez. Bağlantı yalnızca ait olduğu işletmenin adresinde geçerlidir.
 */
class InvitationController extends Controller
{
    public function __construct(
        private readonly OwnerInvitation $invitations,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request, string $token): View
    {
        $membership = $this->resolve($request, $token);

        return view('public.invitation.accept', [
            'membership' => $membership,
            'tenant' => $membership?->tenant,
            'user' => $membership?->user,
            'existingAccount' => $membership?->user?->email_verified_at !== null,
            'token' => $token,
        ]);
    }

    public function accept(Request $request, string $token): View|RedirectResponse
    {
        $membership = $this->resolve($request, $token);

        if ($membership === null || $membership->user === null) {
            return redirect()->route('invitation.show', ['token' => $token]);
        }

        $existingAccount = $membership->user->email_verified_at !== null;

        if ($existingAccount) {
            $data = $request->validate(['current_password' => ['required', 'string']], [], ['current_password' => 'parola']);

            if (! Hash::check($data['current_password'], $membership->user->password)) {
                throw ValidationException::withMessages(['current_password' => 'Parola hatalı.']);
            }

            $this->invitations->acceptExisting($membership);
        } else {
            $data = $request->validate([
                'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
            ], [], ['password' => 'parola']);

            $this->invitations->accept($membership, $data['password']);
        }

        $this->audit->log('tenant.invitation_accepted', $membership->user, $membership->tenant, ['is_owner' => $membership->is_owner], tenantId: $membership->tenant_id);

        return view('public.invitation.accepted', ['tenant' => $membership->tenant, 'existingAccount' => $existingAccount]);
    }

    private function resolve(Request $request, string $token): ?UserTenantMembership
    {
        if (strlen($token) !== 64) {
            return null;
        }

        $membership = $this->invitations->find($token);
        $tenant = IdentifyTenant::tenant($request);

        if ($membership === null || $membership->tenant_id !== $tenant->id) {
            return null;
        }

        return $membership->load(['tenant', 'user']);
    }
}
