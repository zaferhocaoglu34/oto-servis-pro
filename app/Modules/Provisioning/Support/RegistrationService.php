<?php

namespace App\Modules\Provisioning\Support;

use App\Modules\Platform\Enums\BillingCycle;
use App\Modules\Platform\Enums\BusinessType;
use App\Modules\Platform\Enums\RegistrationStatus;
use App\Modules\Platform\Models\RegistrationRequest;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Support\AuditLogger;
use App\Modules\Provisioning\Data\ProvisioningRequest;
use App\Modules\Provisioning\Exceptions\NoDatabaseServerAvailable;
use App\Modules\Provisioning\Exceptions\RegistrationVerificationFailed;
use App\Modules\Provisioning\Mail\RegistrationCodeMail;
use App\Modules\Provisioning\TenantProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Self-service kayıt: talep oluşturma, e-posta kodu, doğrulama ve kurulumun başlatılması.
 *
 * Kod 6 hanelidir, yalnızca HMAC özeti saklanır, süresi ve deneme hakkı sınırlıdır.
 * Deneme hakkı biten veya süresi geçen talep "süresi doldu" olur; kullanıcı yeniden kayıt olur.
 */
class RegistrationService
{
    /** Alt alan adını rezerve eden (henüz sonuçlanmamış) talep durumları. */
    public const OPEN_STATUSES = [RegistrationStatus::PendingVerification, RegistrationStatus::Verified, RegistrationStatus::Provisioning];

    public function __construct(
        private readonly TenantProvisioner $provisioner,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{business_name: string, business_type: string, contact_name: string, email: string, phone: string, city?: string|null, subdomain: string, plan_code?: string|null, billing_cycle?: string|null}  $data
     */
    public function submit(array $data, ?string $ip, ?string $userAgent): RegistrationRequest
    {
        $plan = SubscriptionPlan::query()
            ->where('code', $data['plan_code'] ?? 'baslangic')
            ->where('is_active', true)
            ->where('is_public', true)
            ->first();

        $registration = RegistrationRequest::query()->create([
            'business_name' => $data['business_name'],
            'business_type' => BusinessType::from($data['business_type']),
            'contact_name' => $data['contact_name'],
            'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'],
            'city' => $data['city'] ?? null,
            'requested_subdomain' => $data['subdomain'],
            'plan_id' => $plan?->id,
            'billing_cycle' => BillingCycle::tryFrom((string) ($data['billing_cycle'] ?? '')) ?? BillingCycle::Monthly,
            'terms_accepted_at' => now(),
            'kvkk_acknowledged_at' => now(),
            'status' => RegistrationStatus::PendingVerification,
            'ip_address' => (string) $ip,
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 500) : null,
            'expires_at' => now()->addHours((int) config('platform.registration.request_ttl_hours', 48)),
        ]);

        $this->audit->log('registration.submitted', null, $registration, [
            'subdomain' => $registration->requested_subdomain,
        ]);

        $this->sendCode($registration);

        return $registration;
    }

    /** Yeni kod üretir ve gönderir; önceki kod geçersiz olur, deneme sayacı sıfırlanır. */
    public function sendCode(RegistrationRequest $registration): void
    {
        $this->assertPending($registration);

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $ttl = (int) config('platform.registration.code_ttl_minutes', 15);

        $registration->forceFill([
            'email_code_hash' => $this->hash($registration, $code),
            'email_code_expires_at' => now()->addMinutes($ttl),
            'verification_attempts' => 0,
        ])->save();

        Mail::to($registration->email)->send(new RegistrationCodeMail($code, $ttl));
    }

    /**
     * Kodu doğrular ve işletme kurulumunu başlatır.
     *
     * @throws RegistrationVerificationFailed
     * @throws NoDatabaseServerAvailable
     */
    public function verify(RegistrationRequest $registration, string $code): Tenant
    {
        // Hatalı deneme sayacı kalıcı olsun diye transaction içinde istisna atılmaz; hata mesajı döndürülür.
        $error = null;

        $tenant = DB::connection('master')->transaction(function () use ($registration, $code, &$error): ?Tenant {
            /** @var RegistrationRequest $locked */
            $locked = RegistrationRequest::query()->whereKey($registration->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== RegistrationStatus::PendingVerification) {
                return $locked->tenant_id !== null ? Tenant::query()->find($locked->tenant_id) : null;
            }

            $this->assertPending($locked);

            if ($locked->email_code_hash === null || $locked->email_code_expires_at === null || $locked->email_code_expires_at->isPast()) {
                throw new RegistrationVerificationFailed('Doğrulama kodunun süresi doldu. Yeni kod isteyin.');
            }

            if (! hash_equals($locked->email_code_hash, $this->hash($locked, trim($code)))) {
                $attempts = $locked->verification_attempts + 1;
                $max = (int) config('platform.registration.max_code_attempts', 5);

                if ($attempts >= $max) {
                    $locked->forceFill([
                        'verification_attempts' => $attempts,
                        'email_code_hash' => null,
                        'status' => RegistrationStatus::Expired,
                    ])->save();

                    $this->audit->log('registration.verification_locked', null, $locked, ['attempts' => $attempts]);

                    return null;
                }

                $locked->forceFill(['verification_attempts' => $attempts])->save();
                $error = 'Doğrulama kodu hatalı. Kalan deneme: '.($max - $attempts).'.';

                return null;
            }

            $locked->forceFill([
                'email_verified_at' => now(),
                'email_code_hash' => null,
                'email_code_expires_at' => null,
                'status' => RegistrationStatus::Verified,
            ])->save();

            $this->audit->log('registration.verified', null, $locked);

            return null;
        });

        $registration->refresh();

        if ($error !== null) {
            throw new RegistrationVerificationFailed($error);
        }

        if ($tenant !== null) {
            return $tenant;
        }

        if ($registration->status === RegistrationStatus::Expired) {
            throw new RegistrationVerificationFailed('Çok fazla hatalı deneme yapıldı. Lütfen yeniden kayıt olun.');
        }

        if ($registration->status !== RegistrationStatus::Verified) {
            throw new RegistrationVerificationFailed('Bu kayıt talebi artık geçerli değil.');
        }

        return $this->startProvisioning($registration);
    }

    /** Süresi geçmiş, doğrulanmamış talepleri "süresi doldu" yapar. */
    public function expireStale(): int
    {
        return RegistrationRequest::query()
            ->where('status', RegistrationStatus::PendingVerification)
            ->where('expires_at', '<', now())
            ->update(['status' => RegistrationStatus::Expired, 'email_code_hash' => null, 'updated_at' => now()]);
    }

    private function startProvisioning(RegistrationRequest $registration): Tenant
    {
        if (Tenant::query()->where('subdomain', $registration->requested_subdomain)->exists()) {
            $registration->forceFill(['status' => RegistrationStatus::Rejected])->save();
            $this->audit->log('registration.rejected', null, $registration, ['reason' => 'subdomain_taken']);

            throw new RegistrationVerificationFailed('Bu alt alan adı bu arada başka bir işletme tarafından alındı. Lütfen farklı bir adla yeniden kayıt olun.');
        }

        $plan = $registration->plan_id ? SubscriptionPlan::query()->find($registration->plan_id) : null;

        $tenant = $this->provisioner->start(new ProvisioningRequest(
            legalName: $registration->business_name,
            displayName: $registration->business_name,
            subdomain: $registration->requested_subdomain,
            businessType: $registration->business_type,
            email: $registration->email,
            phone: $registration->phone,
            ownerName: $registration->contact_name,
            ownerEmail: $registration->email,
            planCode: $plan?->code,
            billingCycle: $registration->billing_cycle ?? BillingCycle::Monthly,
            city: $registration->city,
            registrationRequestId: (int) $registration->getKey(),
        ));

        // Kurulum eşzamanlı kuyrukta zaten tamamlanmış olabilir; "tamamlandı" durumunu ezme.
        RegistrationRequest::query()->whereKey($registration->getKey())
            ->where('status', RegistrationStatus::Verified)
            ->update(['status' => RegistrationStatus::Provisioning, 'tenant_id' => $tenant->id, 'updated_at' => now()]);

        return $tenant;
    }

    private function assertPending(RegistrationRequest $registration): void
    {
        if ($registration->status !== RegistrationStatus::PendingVerification || $registration->expires_at->isPast()) {
            throw new RegistrationVerificationFailed('Bu kayıt talebinin süresi doldu. Lütfen yeniden kayıt olun.');
        }
    }

    private function hash(RegistrationRequest $registration, string $code): string
    {
        return hash_hmac('sha256', $registration->uuid.'|'.$code, (string) config('app.key'));
    }
}
