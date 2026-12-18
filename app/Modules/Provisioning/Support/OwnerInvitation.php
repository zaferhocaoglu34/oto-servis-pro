<?php

namespace App\Modules\Provisioning\Support;

use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\UserTenantMembership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * İşletme sahibinin davet bağlantısı. Bağlantıdaki belirteç veritabanında yalnızca
 * SHA-256 özeti olarak saklanır, tek kullanımlıktır ve süresi dolar.
 */
class OwnerInvitation
{
    /** Yeni davet belirteci üretir; önceki bağlantı geçersiz olur. Ham belirteci döndürür. */
    public function issue(UserTenantMembership $membership): string
    {
        $token = Str::random(64);

        $membership->forceFill([
            'invitation_token_hash' => hash('sha256', $token),
            'invitation_expires_at' => now()->addHours((int) config('platform.provisioning.invitation_ttl_hours', 48)),
        ])->save();

        return $token;
    }

    public function url(Tenant $tenant, string $token): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return "{$scheme}://{$tenant->subdomain}.".config('platform.domain').'/davet/'.$token;
    }

    /** Geçerli (süresi dolmamış, kullanılmamış) davete ait üyeliği bulur. */
    public function find(string $token): ?UserTenantMembership
    {
        return UserTenantMembership::query()
            ->where('invitation_token_hash', hash('sha256', $token))
            ->where('status', MembershipStatus::Invited)
            ->where('invitation_expires_at', '>', now())
            ->first();
    }

    /** Parolası olan hesabın daveti kabulü: parola değişmez, üyelik aktifleşir. */
    public function acceptExisting(UserTenantMembership $membership): void
    {
        $membership->forceFill([
            'status' => MembershipStatus::Active,
            'accepted_at' => now(),
            'invitation_token_hash' => null,
            'invitation_expires_at' => null,
        ])->save();
    }

    /** Daveti kabul eder: parola belirlenir, üyelik aktifleşir, belirteç silinir. */
    public function accept(UserTenantMembership $membership, string $password): void
    {
        DB::connection('master')->transaction(function () use ($membership, $password): void {
            $user = $membership->user()->firstOrFail();
            $user->password = $password;
            $user->email_verified_at ??= now();
            $user->save();

            $membership->forceFill([
                'status' => MembershipStatus::Active,
                'accepted_at' => now(),
                'invitation_token_hash' => null,
                'invitation_expires_at' => null,
            ])->save();
        });
    }
}
