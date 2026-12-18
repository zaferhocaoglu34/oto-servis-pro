<?php

namespace Tests\Feature\Provisioning;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Enums\MigrationStatus;
use App\Modules\Platform\Enums\ProvisioningStep;
use App\Modules\Platform\Enums\StepStatus;
use App\Modules\Platform\Enums\SubscriptionStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Subscription;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\TenantDatabaseConnection;
use App\Modules\Platform\Models\TenantProvisioningStep;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Models\UserTenantMembership;
use App\Modules\Provisioning\Events\ProvisioningStepFinishing;
use App\Modules\Provisioning\Events\ProvisioningStepStarting;
use App\Modules\Provisioning\Exceptions\NoDatabaseServerAvailable;
use App\Modules\Provisioning\Exceptions\ProvisioningAlreadyRunning;
use App\Modules\Provisioning\Jobs\ProvisionTenantJob;
use App\Modules\Provisioning\Mail\ProvisioningFailedMail;
use App\Modules\Provisioning\Mail\TenantReadyMail;
use App\Modules\Provisioning\TenantProvisioner;
use App\Modules\Tenancy\TenantContext;
use Database\Seeders\Tenant\TenantStarterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

class TenantProvisioningTest extends TestCase
{
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private function provisioner(): TenantProvisioner
    {
        return app(TenantProvisioner::class);
    }

    public function test_full_provisioning_creates_isolated_database_owner_and_trial(): void
    {
        Mail::fake();
        $this->addProvisioningServer();

        $tenant = $this->provisioner()->start($this->provisioningRequest(['subdomain' => 'yildizoto']));
        $tenant->refresh();

        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertNotNull($tenant->activated_at);
        $this->assertSame('T000001', $tenant->code);
        $this->assertSame(9, TenantProvisioningStep::query()->where('tenant_id', $tenant->id)->where('status', StepStatus::Succeeded)->count());

        $connection = TenantDatabaseConnection::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame('tservis_000001', $connection->database_name);
        $this->assertSame('tts_000001', $connection->username);
        $this->assertSame(MigrationStatus::UpToDate, $connection->migration_status);
        $this->assertTrue($this->databaseExists('tservis_000001'));
        $this->assertSame(1, $this->provisioningServer->fresh()->tenant_count);

        // Geçici parola adım bilgisinden silinmiş olmalı; bağlantı parolası master'da şifreli.
        $allocation = TenantProvisioningStep::query()->where('tenant_id', $tenant->id)->where('step', ProvisioningStep::AllocateIds)->firstOrFail();
        $this->assertArrayNotHasKey('password_encrypted', $allocation->context);
        $rawPassword = DB::connection('master')->table('tenant_database_connections')->where('id', $connection->id)->value('password');
        $this->assertNotSame($connection->password, $rawPassword);

        $owner = User::query()->where('email', 'ayse@yildizoto.example.test')->firstOrFail();
        $membership = UserTenantMembership::query()->where('tenant_id', $tenant->id)->where('user_id', $owner->id)->firstOrFail();
        $this->assertTrue($membership->is_owner);
        $this->assertSame(MembershipStatus::Invited, $membership->status);
        $this->assertNotNull($membership->invitation_token_hash);

        $subscription = Subscription::query()->where('tenant_id', $tenant->id)->sole();
        $this->assertSame(SubscriptionStatus::Trialing, $subscription->status);
        $this->assertEqualsWithDelta(now()->addDays(14)->timestamp, $subscription->trial_ends_at->timestamp, 120);

        app(TenantContext::class)->run($tenant, function () use ($owner): void {
            $employee = Employee::query()->where('user_id', $owner->id)->sole();
            $this->assertTrue($employee->hasRole(PermissionCatalog::OWNER_ROLE));
            $this->assertSame('Ayşe', $employee->first_name);
            $this->assertSame(1, Branch::query()->count());
            $this->assertTrue($employee->branches()->where('code', TenantStarterDataSeeder::BRANCH_CODE)->exists());
            $this->assertSame(count(TenantStarterDataSeeder::VEHICLE_BRANDS), DB::connection('tenant')->table('vehicle_brands')->count());
        });

        Mail::assertSent(TenantReadyMail::class, fn (TenantReadyMail $mail) => $mail->hasTo('ayse@yildizoto.example.test')
            && str_contains((string) $mail->invitationUrl, '://yildizoto.'.config('platform.domain').'/davet/'));
        Mail::assertSentCount(1);

        $this->assertTrue(AuditLog::query()->where('event', 'tenant.provisioning_completed')->where('tenant_id', $tenant->id)->exists());
    }

    /** @return array<string, array{ProvisioningStep, class-string}> */
    public static function interruptionPoints(): array
    {
        $points = [];

        foreach (ProvisioningStep::cases() as $step) {
            if (in_array($step, [ProvisioningStep::CreateRecord, ProvisioningStep::AllocateIds], true)) {
                continue;
            }

            $points[$step->value.' (başlarken)'] = [$step, ProvisioningStepStarting::class];
            $points[$step->value.' (iş bittikten sonra)'] = [$step, ProvisioningStepFinishing::class];
        }

        return $points;
    }

    /**
     * Kurulum herhangi bir adımda (adımın işi yapılmadan ya da yapıldıktan sonra) kesilirse
     * yeniden çalıştırma eksiksiz ve tekrarsız tamamlar.
     */
    #[DataProvider('interruptionPoints')]
    public function test_provisioning_resumes_after_interruption_at_any_step(ProvisioningStep $step, string $eventClass): void
    {
        Mail::fake();
        Queue::fake();
        $this->addProvisioningServer();

        $armed = true;
        Event::listen($eventClass, function (ProvisioningStepStarting|ProvisioningStepFinishing $event) use ($step, &$armed): void {
            if ($armed && $event->step === $step) {
                $armed = false;

                throw new RuntimeException("Test kesintisi: {$step->value}");
            }
        });

        $tenant = $this->provisioner()->start($this->provisioningRequest(['subdomain' => 'kesinti']));
        Queue::assertPushed(ProvisionTenantJob::class, fn (ProvisionTenantJob $job) => $job->tenantId === $tenant->id);

        try {
            $this->provisioner()->run($tenant);
            $this->fail('Kesinti bekleniyordu.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Test kesintisi', $e->getMessage());
        }

        $failedRow = TenantProvisioningStep::query()->where('tenant_id', $tenant->id)->where('step', $step)->firstOrFail();
        $this->assertSame(StepStatus::Failed, $failedRow->status);
        $this->assertStringContainsString('Test kesintisi', (string) $failedRow->last_error);

        // İkinci çalıştırma (kuyruğun yeniden denemesi ya da "kaldığı yerden devam et").
        $this->provisioner()->run($tenant->fresh());

        $tenant->refresh();
        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertSame(9, TenantProvisioningStep::query()->where('tenant_id', $tenant->id)->where('status', StepStatus::Succeeded)->count());
        $this->assertSame(2, $failedRow->fresh()->attempts);

        $this->assertSame(1, TenantDatabaseConnection::query()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(1, UserTenantMembership::query()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(1, Subscription::query()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(1, $this->provisioningServer->fresh()->tenant_count);
        Mail::assertSentCount(1);

        app(TenantContext::class)->run($tenant, function (): void {
            $this->assertSame(1, Employee::query()->count());
            $this->assertSame(1, Branch::query()->count());
            $this->assertSame(1, DB::connection('tenant')->table('warehouses')->count());
            $this->assertSame(count(TenantStarterDataSeeder::VEHICLE_BRANDS), DB::connection('tenant')->table('vehicle_brands')->count());
            $this->assertSame(1, DB::connection('tenant')->table('model_has_roles')->count());
        });
    }

    public function test_interruption_inside_registration_steps_rolls_back_and_can_be_retried(): void
    {
        Mail::fake();
        Queue::fake();
        $this->addProvisioningServer();

        $armed = true;
        Event::listen(ProvisioningStepFinishing::class, function (ProvisioningStepFinishing $event) use (&$armed): void {
            if ($armed && $event->step === ProvisioningStep::AllocateIds) {
                $armed = false;

                throw new RuntimeException('Test kesintisi');
            }
        });

        $request = $this->provisioningRequest(['subdomain' => 'geriall']);

        try {
            $this->provisioner()->start($request);
            $this->fail('Kesinti bekleniyordu.');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, Tenant::query()->count());
        $this->assertSame(0, TenantProvisioningStep::query()->count());

        $tenant = $this->provisioner()->start($request);
        $this->assertSame(TenantStatus::Pending, $tenant->status);
        $this->assertSame(2, TenantProvisioningStep::query()->where('tenant_id', $tenant->id)->where('status', StepStatus::Succeeded)->count());
    }

    public function test_second_runner_is_refused_while_lock_is_held_by_another_session(): void
    {
        Mail::fake();
        Queue::fake();
        $this->addProvisioningServer();
        $tenant = $this->provisioner()->start($this->provisioningRequest(['subdomain' => 'kilitli']));

        // Ayrı bir MySQL oturumu (başka bir süreç/sunucu gibi) kilidi tutar.
        config(['database.connections.lock_holder' => config('database.connections.master')]);
        $holder = DB::connection('lock_holder');
        $lockName = 'osp_prov_'.substr(sha1(DB::connection('master')->getDatabaseName()), 0, 12).'_'.$tenant->id;
        $this->assertSame(1, (int) $holder->selectOne('SELECT GET_LOCK(?, 0) AS l', [$lockName])->l);

        try {
            $this->provisioner()->run($tenant);
            $this->fail('Kilit nedeniyle reddedilmeliydi.');
        } catch (ProvisioningAlreadyRunning) {
        }

        // Kuyruk işi kilit doluysa sessizce çıkar; adımlara dokunulmaz.
        (new ProvisionTenantJob($tenant->id))->handle($this->provisioner());
        $this->assertSame(7, TenantProvisioningStep::query()->where('tenant_id', $tenant->id)->where('status', StepStatus::Pending)->count());

        $holder->selectOne('SELECT RELEASE_LOCK(?) AS r', [$lockName]);
        $holder->disconnect();

        $this->provisioner()->run($tenant);
        $this->assertSame(TenantStatus::Active, $tenant->fresh()->status);
    }

    public function test_exhausted_retries_mark_tenant_failed_and_notify_admins(): void
    {
        Mail::fake();
        Queue::fake();
        $this->addProvisioningServer();
        $admin = $this->makeSuperAdmin();

        Event::listen(ProvisioningStepStarting::class, function (ProvisioningStepStarting $event): void {
            if ($event->step === ProvisioningStep::RunMigrations) {
                throw new RuntimeException("Bağlantı hatası IDENTIFIED BY 'cok-gizli'");
            }
        });

        $tenant = $this->provisioner()->start($this->provisioningRequest(['subdomain' => 'hatali']));
        $job = new ProvisionTenantJob($tenant->id);
        $this->assertSame([60, 300, 900], $job->backoff());
        $this->assertSame(4, $job->tries);

        try {
            $job->handle($this->provisioner());
        } catch (RuntimeException $e) {
            $job->failed($e);
        }

        $tenant->refresh();
        $this->assertSame(TenantStatus::ProvisionFailed, $tenant->status);

        $row = TenantProvisioningStep::query()->where('tenant_id', $tenant->id)->where('step', ProvisioningStep::RunMigrations)->firstOrFail();
        $this->assertSame(StepStatus::Failed, $row->status);
        $this->assertStringNotContainsString('cok-gizli', (string) $row->last_error);

        $audit = AuditLog::query()->where('event', 'tenant.provisioning_failed')->sole();
        $this->assertSame('critical', $audit->severity->value);
        $this->assertStringNotContainsString('cok-gizli', json_encode($audit->properties));

        Mail::assertSent(ProvisioningFailedMail::class, fn (ProvisioningFailedMail $mail) => $mail->hasTo($admin->email)
            && $mail->stepLabel === ProvisioningStep::RunMigrations->label());
    }

    public function test_start_is_idempotent_for_the_same_registration_request(): void
    {
        Queue::fake();
        $this->addProvisioningServer();

        $registrationId = DB::connection('master')->table('registration_requests')->insertGetId([
            'uuid' => (string) str()->uuid7(),
            'business_name' => 'Tekrar Oto',
            'business_type' => 'auto_service',
            'contact_name' => 'Ali Veli',
            'email' => 'ali@example.test',
            'phone' => '+905551112233',
            'requested_subdomain' => 'tekrar',
            'terms_accepted_at' => now(),
            'kvkk_acknowledged_at' => now(),
            'status' => 'verified',
            'ip_address' => '127.0.0.1',
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = $this->provisioningRequest(['subdomain' => 'tekrar', 'registrationRequestId' => $registrationId]);
        $first = $this->provisioner()->start($request);
        $second = $this->provisioner()->start($request);

        $this->assertTrue($first->is($second));
        $this->assertSame(1, Tenant::query()->count());
        Queue::assertPushed(ProvisionTenantJob::class, 1);
    }

    public function test_start_fails_cleanly_without_available_database_server(): void
    {
        Queue::fake();
        $this->addProvisioningServer(['accepting_new' => false]);

        $this->expectException(NoDatabaseServerAvailable::class);

        try {
            $this->provisioner()->start($this->provisioningRequest());
        } finally {
            $this->assertSame(0, Tenant::query()->count());
        }
    }

    public function test_existing_verified_user_becomes_active_owner_without_invitation(): void
    {
        Mail::fake();
        $this->addProvisioningServer();

        $user = User::query()->create([
            'name' => 'Mevcut Kullanıcı',
            'email' => 'mevcut@example.test',
            'password' => 'Mevcut-Parola-2026',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $tenant = $this->provisioner()->start($this->provisioningRequest(['subdomain' => 'ikinci', 'ownerEmail' => 'mevcut@example.test']));

        $membership = UserTenantMembership::query()->where('tenant_id', $tenant->id)->sole();
        $this->assertSame(MembershipStatus::Active, $membership->status);
        $this->assertNull($membership->invitation_token_hash);
        $this->assertTrue(password_verify('Mevcut-Parola-2026', $user->fresh()->password));
        Mail::assertSent(TenantReadyMail::class, fn (TenantReadyMail $mail) => $mail->invitationUrl === null);
    }
}
