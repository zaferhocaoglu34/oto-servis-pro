<?php

namespace App\Modules\Provisioning;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Enums\MigrationStatus;
use App\Modules\Platform\Enums\ProvisioningStep;
use App\Modules\Platform\Enums\RegistrationStatus;
use App\Modules\Platform\Enums\Severity;
use App\Modules\Platform\Enums\StepStatus;
use App\Modules\Platform\Enums\SubscriptionStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Enums\UserStatus;
use App\Modules\Platform\Models\DatabaseServer;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\Models\RegistrationRequest;
use App\Modules\Platform\Models\Subscription;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Models\SystemSetting;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\TenantDatabaseConnection;
use App\Modules\Platform\Models\TenantProvisioningStep;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Models\UserTenantMembership;
use App\Modules\Platform\Support\AuditLogger;
use App\Modules\Platform\Support\SequenceGenerator;
use App\Modules\Provisioning\Data\ProvisioningRequest;
use App\Modules\Provisioning\Events\ProvisioningStepFinishing;
use App\Modules\Provisioning\Events\ProvisioningStepStarting;
use App\Modules\Provisioning\Jobs\ProvisionTenantJob;
use App\Modules\Provisioning\Mail\ProvisioningFailedMail;
use App\Modules\Provisioning\Mail\TenantReadyMail;
use App\Modules\Provisioning\Support\DatabaseServerSelector;
use App\Modules\Provisioning\Support\OwnerInvitation;
use App\Modules\Provisioning\Support\ProvisioningLock;
use App\Modules\Provisioning\Support\TenantDatabaseCreator;
use App\Modules\Tenancy\Support\TenantMigrator;
use App\Modules\Tenancy\TenantContext;
use Database\Seeders\Tenant\TenantBaselineSeeder;
use Database\Seeders\Tenant\TenantStarterDataSeeder;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * İşletme kurulum hattı (9 adım).
 *
 * Adım 1–2 (kayıt ve kimlik/ad üretimi) start() içinde tek master transaction'ında yapılır.
 * Adım 3–9 kuyruk işinde run() ile, işletme bazında kilit altında çalışır. Her adımın sonucu
 * tenant_provisioning_steps tablosuna yazılır; tamamlanmış adımlar tekrar çalıştırılmaz,
 * yarıda kalan adım baştan çalıştırıldığında aynı sonucu üretir (idempotent).
 */
class TenantProvisioner
{
    public function __construct(
        private readonly SequenceGenerator $sequences,
        private readonly DatabaseServerSelector $servers,
        private readonly TenantDatabaseCreator $databases,
        private readonly TenantMigrator $migrator,
        private readonly TenantContext $context,
        private readonly OwnerInvitation $invitations,
        private readonly ProvisioningLock $lock,
        private readonly AuditLogger $audit,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Adım 1–2: işletme kaydını, kimliğini ve veritabanı adını oluşturur, kurulum işini kuyruğa atar.
     * Aynı kayıt talebi için ikinci kez çağrılırsa yeni işletme açmaz, mevcut olanı döndürür.
     */
    public function start(ProvisioningRequest $request, ?PlatformAdmin $actor = null): Tenant
    {
        if ($request->registrationRequestId !== null) {
            $existing = Tenant::query()->where('registration_request_id', $request->registrationRequestId)->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        $tenant = DB::connection('master')->transaction(function () use ($request): Tenant {
            $this->events->dispatch(new ProvisioningStepStarting(null, ProvisioningStep::CreateRecord));

            $tenant = Tenant::query()->create([
                'code' => $this->sequences->formatted('tenant', 'T', 6),
                'subdomain' => Str::lower($request->subdomain),
                'legal_name' => $request->legalName,
                'display_name' => $request->displayName,
                'business_type' => $request->businessType,
                'tax_office' => $request->taxOffice,
                'tax_number' => $request->taxNumber,
                'email' => Str::lower($request->email),
                'phone' => $request->phone,
                'city' => $request->city,
                'district' => $request->district,
                'address' => $request->address,
                'status' => TenantStatus::Pending,
                'status_changed_at' => now(),
                'registration_request_id' => $request->registrationRequestId,
                'created_by_admin_id' => $request->createdByAdminId,
            ]);

            foreach (ProvisioningStep::cases() as $step) {
                $tenant->provisioningSteps()->create([
                    'step' => $step,
                    'sequence' => $step->sequence(),
                    'status' => StepStatus::Pending,
                ]);
            }

            $this->events->dispatch(new ProvisioningStepFinishing($tenant, ProvisioningStep::CreateRecord));
            $this->markInlineStepSucceeded($tenant, ProvisioningStep::CreateRecord, ['source' => $request->registrationRequestId ? 'registration' : 'admin']);

            $this->events->dispatch(new ProvisioningStepStarting($tenant, ProvisioningStep::AllocateIds));

            $server = $this->servers->select();
            $number = substr($tenant->code, 1);

            $this->markInlineStepSucceeded($tenant, ProvisioningStep::AllocateIds, [
                'database_server_id' => $server->getKey(),
                'database_name' => TenantDatabaseCreator::databaseName($number),
                'username' => TenantDatabaseCreator::username($number),
                // Parola yalnızca bağlantı kaydı oluşana kadar burada şifreli durur, sonra silinir.
                'password_encrypted' => Crypt::encryptString(Str::password(32, symbols: false)),
            ], fireFinishing: true);

            $this->stepRow($tenant, ProvisioningStep::CreateOwner)->update(['context' => [
                'owner_name' => $request->ownerName,
                'owner_email' => Str::lower($request->ownerEmail),
            ]]);
            $this->stepRow($tenant, ProvisioningStep::StartSubscription)->update(['context' => [
                'plan_code' => $request->planCode,
                'billing_cycle' => $request->billingCycle->value,
                'trial_days' => $request->trialDays,
            ]]);

            return $tenant;
        });

        $this->audit->log('tenant.provisioning_started', $actor, $tenant, ['code' => $tenant->code], tenantId: $tenant->id);

        ProvisionTenantJob::dispatch($tenant->id);

        return $tenant;
    }

    /**
     * Adım 3–9: bekleyen veya hatalı adımları sırayla çalıştırır.
     */
    public function run(Tenant $tenant): void
    {
        $ranSteps = $this->lock->run($tenant, function () use ($tenant): int {
            $tenant->refresh();
            $pending = $tenant->provisioningSteps()->where('status', '!=', StepStatus::Succeeded)->orderBy('sequence')->get();

            if ($pending->isEmpty()) {
                return 0;
            }

            if (in_array($tenant->status, [TenantStatus::Pending, TenantStatus::ProvisionFailed], true)) {
                $this->changeStatus($tenant, TenantStatus::Provisioning);
            }

            foreach ($pending as $row) {
                if (in_array($row->step, [ProvisioningStep::CreateRecord, ProvisioningStep::AllocateIds], true)) {
                    throw new LogicException('Kayıt ve kimlik adımları kurulum başlatılırken tamamlanmış olmalıdır.');
                }

                $this->runStep($tenant, $row);
            }

            return $pending->count();
        });

        if ($ranSteps > 0) {
            $this->audit->log('tenant.provisioning_completed', null, $tenant, ['code' => $tenant->code], tenantId: $tenant->id);
        }
    }

    /**
     * Süper adminin "kaldığı yerden devam et" işlemi: kurulum işini yeniden kuyruğa atar.
     */
    public function resume(Tenant $tenant, PlatformAdmin $actor): void
    {
        if ($tenant->status === TenantStatus::Active) {
            throw new LogicException('Kurulumu tamamlanmış işletme için devam ettirilemez.');
        }

        $this->audit->log('tenant.provisioning_resumed', $actor, $tenant, ['code' => $tenant->code], Severity::Warning, $tenant->id);

        ProvisionTenantJob::dispatch($tenant->id);
    }

    /**
     * Tüm otomatik denemeler bittiğinde çağrılır: işletme "kurulum hatalı" olur ve süper adminlere bildirilir.
     */
    public function markFailed(Tenant $tenant, Throwable $exception): void
    {
        $tenant->refresh();
        $this->changeStatus($tenant, TenantStatus::ProvisionFailed);

        $failedStep = $tenant->provisioningSteps()->where('status', StepStatus::Failed)->orderBy('sequence')->first();
        $error = $failedStep->last_error ?? $this->sanitizeError($exception);

        $this->audit->log('tenant.provisioning_failed', null, $tenant, [
            'code' => $tenant->code,
            'step' => $failedStep?->step->value,
            'error' => $error,
        ], Severity::Critical, $tenant->id);

        $detailUrl = route('admin.tenants.show', $tenant);
        $recipients = PlatformAdmin::query()->where('is_active', true)->pluck('email')->all();

        if ($recipients !== []) {
            Mail::to($recipients)->send(new ProvisioningFailedMail($tenant, $failedStep?->step->label() ?? 'Bilinmiyor', $error, $detailUrl));
        }
    }

    /**
     * Sahibine davet bağlantısını yeniden gönderir (önceki bağlantı geçersiz olur).
     */
    public function resendInvitation(Tenant $tenant, PlatformAdmin $actor): void
    {
        $membership = $this->ownerMembership($tenant);

        if ($membership === null || $membership->status !== MembershipStatus::Invited) {
            throw new LogicException('Bekleyen bir sahip daveti yok.');
        }

        $this->sendReadyMail($tenant, $membership);
        $this->audit->log('tenant.owner_invitation_resent', $actor, $tenant, ['code' => $tenant->code], tenantId: $tenant->id);
    }

    private function runStep(Tenant $tenant, TenantProvisioningStep $row): void
    {
        $row->forceFill([
            'status' => StepStatus::Running,
            'attempts' => $row->attempts + 1,
            'started_at' => now(),
            'finished_at' => null,
            'last_error' => null,
        ])->save();

        try {
            $this->events->dispatch(new ProvisioningStepStarting($tenant, $row->step));

            match ($row->step) {
                ProvisioningStep::CreateDatabase => $this->createDatabase($tenant),
                ProvisioningStep::StoreConnection => $this->storeConnection($tenant),
                ProvisioningStep::RunMigrations => $this->migrator->migrate($tenant),
                ProvisioningStep::CreateOwner => $this->createOwner($tenant),
                ProvisioningStep::SeedDefaults => $this->seedDefaults($tenant),
                ProvisioningStep::StartSubscription => $this->startSubscription($tenant),
                ProvisioningStep::Activate => $this->activate($tenant),
                default => throw new LogicException("Beklenmeyen adım: {$row->step->value}"),
            };

            $this->events->dispatch(new ProvisioningStepFinishing($tenant, $row->step));
        } catch (Throwable $e) {
            $row->refresh()->forceFill([
                'status' => StepStatus::Failed,
                'finished_at' => now(),
                'last_error' => $this->sanitizeError($e, $tenant),
            ])->save();

            throw $e;
        }

        $row->refresh()->forceFill(['status' => StepStatus::Succeeded, 'finished_at' => now()])->save();
    }

    /** Adım 3: veritabanı ve kısıtlı kullanıcı. */
    private function createDatabase(Tenant $tenant): void
    {
        $allocation = $this->allocation($tenant);
        $password = $allocation['password_encrypted'] ?? null;

        if ($password === null) {
            throw new RuntimeException('Veritabanı parolası bulunamadı; bağlantı kaydı zaten oluşmuş olmalı.');
        }

        $this->databases->ensure(
            DatabaseServer::query()->findOrFail($allocation['database_server_id']),
            $allocation['database_name'],
            $allocation['username'],
            Crypt::decryptString($password),
        );
    }

    /** Adım 4: şifreli bağlantı kaydı; ardından geçici parola adım bilgisinden silinir. */
    private function storeConnection(Tenant $tenant): void
    {
        $allocation = $this->allocation($tenant);
        $existing = TenantDatabaseConnection::query()->where('tenant_id', $tenant->id)->first();

        if ($existing === null) {
            TenantDatabaseConnection::query()->create([
                'tenant_id' => $tenant->id,
                'database_server_id' => $allocation['database_server_id'],
                'database_name' => $allocation['database_name'],
                'username' => $allocation['username'],
                'password' => Crypt::decryptString($allocation['password_encrypted']),
                'migration_status' => MigrationStatus::Pending,
            ]);
        }

        $server = DatabaseServer::query()->findOrFail($allocation['database_server_id']);
        $server->forceFill(['tenant_count' => $server->connections()->count()])->save();

        $row = $this->stepRow($tenant, ProvisioningStep::AllocateIds);
        $row->update(['context' => array_diff_key($row->context ?? [], ['password_encrypted' => true])]);
    }

    /** Adım 6: sahibin master hesabı, üyeliği ve işletmedeki personel kaydı. */
    private function createOwner(Tenant $tenant): void
    {
        $owner = $this->stepRow($tenant, ProvisioningStep::CreateOwner)->context ?? [];
        $email = $owner['owner_email'] ?? throw new RuntimeException('Sahip e-postası eksik.');
        $name = $owner['owner_name'] ?? $email;

        $user = User::query()->where('email', $email)->first();
        $isNewUser = $user === null;

        $user ??= User::query()->create([
            'name' => $name,
            'email' => $email,
            // Kullanılamaz rastgele parola; gerçek parolayı sahip davet bağlantısıyla belirler.
            'password' => Str::random(64),
            'status' => UserStatus::Active,
        ]);

        // Daha önce parolasını belirlemiş (doğrulanmış) bir hesap davetsiz eklenir.
        $hasUsablePassword = ! $isNewUser && $user->email_verified_at !== null;

        UserTenantMembership::query()->firstOrCreate(
            ['user_id' => $user->id, 'tenant_id' => $tenant->id],
            [
                'is_owner' => true,
                'status' => $hasUsablePassword ? MembershipStatus::Active : MembershipStatus::Invited,
                'accepted_at' => $hasUsablePassword ? now() : null,
            ],
        );

        [$firstName, $lastName] = $this->splitName($name);

        $this->context->run($tenant, function () use ($user, $firstName, $lastName, $email): void {
            Employee::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['first_name' => $firstName, 'last_name' => $lastName, 'email' => $email, 'can_login' => true, 'status' => 'active'],
            );
        });
    }

    /** Adım 7: roller, izinler, ayarlar, birimler, şube, depo, kasa, markalar; sahibe rol ve şube atanır. */
    private function seedDefaults(Tenant $tenant): void
    {
        $ownerUserId = $this->ownerMembership($tenant)?->user_id;

        $this->context->run($tenant, function () use ($ownerUserId): void {
            app()->call([app(TenantBaselineSeeder::class), 'run']);
            app()->call([app(TenantStarterDataSeeder::class), 'run']);

            $employee = Employee::query()->where('user_id', $ownerUserId)->firstOrFail();
            $employee->assignRole(PermissionCatalog::OWNER_ROLE);

            $branch = Branch::query()->where('code', TenantStarterDataSeeder::BRANCH_CODE)->firstOrFail();
            $employee->branches()->syncWithoutDetaching([$branch->id => ['is_primary' => true]]);
        });
    }

    /** Adım 8: deneme aboneliği kaydı (ödeme ve kısıtlama kuralları Aşama 11'de). */
    private function startSubscription(Tenant $tenant): void
    {
        $hasLive = Subscription::query()->where('tenant_id', $tenant->id)->get()->contains(fn (Subscription $s) => $s->status->isLive());

        if ($hasLive) {
            return;
        }

        $options = $this->stepRow($tenant, ProvisioningStep::StartSubscription)->context ?? [];
        $planCode = $options['plan_code'] ?? 'baslangic';
        $plan = SubscriptionPlan::query()->where('code', $planCode)->where('is_active', true)->first()
            ?? throw new RuntimeException("Abonelik paketi bulunamadı: {$planCode}");

        $cycle = $options['billing_cycle'] ?? 'monthly';
        $trialDays = (int) ($options['trial_days']
            ?? $plan->trial_days
            ?? SystemSetting::query()->where('key', 'trial.default_days')->value('value')
            ?? 14);
        $trialEndsAt = now()->addDays($trialDays);

        Subscription::query()->create([
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'billing_cycle' => $cycle,
            'status' => SubscriptionStatus::Trialing,
            'price' => $cycle === 'yearly' ? $plan->yearly_price : $plan->monthly_price,
            'currency' => $plan->currency,
            'trial_ends_at' => $trialEndsAt,
            'current_period_start' => now(),
            'current_period_end' => $trialEndsAt,
        ]);
    }

    /** Adım 9: işletme aktif olur, hoş geldin e-postası bir kez gönderilir. */
    private function activate(Tenant $tenant): void
    {
        if ($tenant->status !== TenantStatus::Active) {
            $this->changeStatus($tenant, TenantStatus::Active);
            $tenant->forceFill(['activated_at' => $tenant->activated_at ?? now()])->save();
        }

        if ($tenant->registration_request_id !== null) {
            RegistrationRequest::query()->whereKey($tenant->registration_request_id)
                ->update(['status' => RegistrationStatus::Completed, 'tenant_id' => $tenant->id]);
        }

        $row = $this->stepRow($tenant, ProvisioningStep::Activate);

        if (isset($row->context['welcome_mail_sent_at'])) {
            return;
        }

        $membership = $this->ownerMembership($tenant) ?? throw new RuntimeException('İşletme sahibi üyeliği bulunamadı.');
        $this->sendReadyMail($tenant, $membership);

        $row->update(['context' => array_merge($row->context ?? [], ['welcome_mail_sent_at' => now()->toIso8601String()])]);
    }

    private function sendReadyMail(Tenant $tenant, UserTenantMembership $membership): void
    {
        $user = $membership->user()->firstOrFail();
        $invitationUrl = $membership->status === MembershipStatus::Invited
            ? $this->invitations->url($tenant, $this->invitations->issue($membership))
            : null;

        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        Mail::to($user->email)->send(new TenantReadyMail(
            $tenant,
            $user->name,
            "{$scheme}://{$tenant->subdomain}.".config('platform.domain'),
            $invitationUrl,
            (int) config('platform.provisioning.invitation_ttl_hours', 48),
        ));
    }

    private function ownerMembership(Tenant $tenant): ?UserTenantMembership
    {
        return UserTenantMembership::query()->where('tenant_id', $tenant->id)->where('is_owner', true)->orderBy('id')->first();
    }

    /** @return array<string, mixed> */
    private function allocation(Tenant $tenant): array
    {
        return $this->stepRow($tenant, ProvisioningStep::AllocateIds)->context
            ?? throw new RuntimeException('Veritabanı ad ve sunucu bilgisi bulunamadı.');
    }

    private function stepRow(Tenant $tenant, ProvisioningStep $step): TenantProvisioningStep
    {
        return TenantProvisioningStep::query()->where('tenant_id', $tenant->id)->where('step', $step)->firstOrFail();
    }

    /** @param  array<string, mixed>  $context */
    private function markInlineStepSucceeded(Tenant $tenant, ProvisioningStep $step, array $context, bool $fireFinishing = false): void
    {
        if ($fireFinishing) {
            $this->events->dispatch(new ProvisioningStepFinishing($tenant, $step));
        }

        $this->stepRow($tenant, $step)->forceFill([
            'status' => StepStatus::Succeeded,
            'attempts' => 1,
            'started_at' => now(),
            'finished_at' => now(),
            'context' => $context,
        ])->save();
    }

    private function changeStatus(Tenant $tenant, TenantStatus $status): void
    {
        if ($tenant->status === $status) {
            return;
        }

        $tenant->forceFill(['status' => $status, 'status_changed_at' => now()])->save();
    }

    /** Hata mesajından parola ve bağlantı sırlarını ayıklar. */
    private function sanitizeError(Throwable $e, ?Tenant $tenant = null): string
    {
        $message = preg_replace("/IDENTIFIED BY\\s+'[^']*'/i", "IDENTIFIED BY '[gizlendi]'", $e->getMessage()) ?? '';

        if ($tenant !== null) {
            $encrypted = TenantProvisioningStep::query()->where('tenant_id', $tenant->id)
                ->where('step', ProvisioningStep::AllocateIds)->first()?->context['password_encrypted'] ?? null;

            if (is_string($encrypted)) {
                $message = str_replace(Crypt::decryptString($encrypted), '[gizlendi]', $message);
            }
        }

        return Str::limit(class_basename($e).': '.$message, 2000);
    }

    /** @return array{0: string, 1: string} */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [$name];
        $last = count($parts) > 1 ? array_pop($parts) : '';

        return [implode(' ', $parts), $last];
    }
}
