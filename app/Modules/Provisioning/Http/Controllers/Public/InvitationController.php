<?php

namespace App\Modules\Provisioning\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\UserTenantMembership;
use App\Modules\Platform\Support\AuditLogger;
use App\Modules\Provisioning\Support\OwnerInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * İşletme sahibinin davet bağlantısı (işletmenin alt alan adında): parola belirleme.
 * Bağlantı yalnızca ait olduğu işletmenin adresinde geçerlidir.
 */
class InvitationController extends Controller
{
    public function __construct(
        private readonly OwnerInvitation $invitations,
        private readonly AuditLogger $audit,
    ) {}

    public function show(string $subdomain, string $token): View
    {
        $membership = $this->resolve($subdomain, $token);

        return view('public.invitation.accept', [
            'membership' => $membership,
            'tenant' => $membership?->tenant,
            'user' => $membership?->user,
            'token' => $token,
        ]);
    }

    public function accept(Request $request, string $subdomain, string $token): View|RedirectResponse
    {
        $membership = $this->resolve($subdomain, $token);

        if ($membership === null) {
            return redirect()->route('invitation.show', ['subdomain' => $subdomain, 'token' => $token]);
        }

        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ], [], ['password' => 'parola']);

        $this->invitations->accept($membership, $data['password']);

        $this->audit->log('tenant.owner_invitation_accepted', $membership->user, $membership->tenant, [], tenantId: $membership->tenant_id);

        return view('public.invitation.accepted', ['tenant' => $membership->tenant]);
    }

    private function resolve(string $subdomain, string $token): ?UserTenantMembership
    {
        if (strlen($token) !== 64) {
            return null;
        }

        $membership = $this->invitations->find($token);

        if ($membership === null) {
            return null;
        }

        $membership->load(['tenant', 'user']);

        return $membership->tenant instanceof Tenant && hash_equals($membership->tenant->subdomain, mb_strtolower($subdomain))
            ? $membership
            : null;
    }
}
