<?php

namespace Tests\Feature\Provisioning;

use App\Modules\Platform\Enums\RegistrationStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\RegistrationRequest;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Provisioning\Mail\RegistrationCodeMail;
use App\Modules\Provisioning\Mail\TenantReadyMail;
use App\Modules\Provisioning\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

class SelfServiceRegistrationTest extends TestCase
{
    use InteractsWithProvisioning;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['platform.registration.enabled' => true, 'platform.turnstile.secret_key' => null]);
        RateLimiter::clear('registration-submit|127.0.0.1');
    }

    private function url(string $path = ''): string
    {
        return 'http://'.config('platform.domain').'/kayit'.($path === '' ? '' : '/'.ltrim($path, '/'));
    }

    /** @return array<string, mixed> */
    private function formData(array $overrides = []): array
    {
        return array_merge([
            'business_name' => 'Güneş Oto Servis',
            'business_type' => 'auto_service',
            'contact_name' => 'Zeynep Güneş',
            'email' => 'Zeynep@Gunes.example.test',
            'phone' => '0532 000 11 22',
            'city' => 'İstanbul',
            'subdomain' => 'gunesoto',
            'terms' => '1',
            'kvkk' => '1',
        ], $overrides);
    }

    private function submitAndCaptureCode(array $overrides = []): array
    {
        $this->post($this->url(), $this->formData($overrides))->assertRedirect();

        $registration = RegistrationRequest::query()->latest('id')->firstOrFail();
        $code = null;
        Mail::assertQueued(RegistrationCodeMail::class, function (RegistrationCodeMail $mail) use (&$code, $registration): bool {
            $code = $mail->code;

            return $mail->hasTo($registration->email);
        });

        return [$registration, $code];
    }

    public function test_registration_is_hidden_when_disabled(): void
    {
        config(['platform.registration.enabled' => false]);

        $this->get($this->url())->assertNotFound();
        $this->post($this->url(), $this->formData())->assertNotFound();
    }

    public function test_full_self_service_flow_provisions_tenant(): void
    {
        Mail::fake();
        $this->addProvisioningServer();

        $this->get($this->url())->assertOk()->assertSee('Panel adresiniz');

        [$registration, $code] = $this->submitAndCaptureCode();

        $this->assertSame(RegistrationStatus::PendingVerification, $registration->status);
        $this->assertSame('zeynep@gunes.example.test', $registration->email);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertNotSame($code, $registration->email_code_hash);
        $this->assertNotNull($registration->terms_accepted_at);
        $this->assertNotNull($registration->kvkk_acknowledged_at);

        $this->get($this->url("{$registration->uuid}/dogrula"))->assertOk()->assertSee('zeynep@gunes.example.test');

        $this->post($this->url("{$registration->uuid}/dogrula"), ['code' => $code])
            ->assertRedirect($this->url("{$registration->uuid}/durum"));

        $registration->refresh();
        $tenant = Tenant::query()->where('registration_request_id', $registration->id)->sole();
        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertSame('gunesoto', $tenant->subdomain);
        $this->assertSame(RegistrationStatus::Completed, $registration->status);
        $this->assertSame($tenant->id, $registration->tenant_id);
        $this->assertNotNull($registration->email_verified_at);
        $this->assertNull($registration->email_code_hash);

        Mail::assertSent(TenantReadyMail::class, fn (TenantReadyMail $mail) => $mail->hasTo('zeynep@gunes.example.test'));

        $this->get($this->url("{$registration->uuid}/durum"))->assertOk()->assertSee('Paneliniz hazır');

        // Aynı kodu ikinci kez göndermek yeni işletme açmaz.
        $this->post($this->url("{$registration->uuid}/dogrula"), ['code' => $code])->assertRedirect($this->url("{$registration->uuid}/durum"));
        $this->assertSame(1, Tenant::query()->count());
    }

    public function test_wrong_codes_are_counted_and_lock_the_request(): void
    {
        Mail::fake();
        Queue::fake();
        $this->addProvisioningServer();

        [$registration, $code] = $this->submitAndCaptureCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 1; $i <= 4; $i++) {
            $this->post($this->url("{$registration->uuid}/dogrula"), ['code' => $wrong])
                ->assertSessionHasErrors(['code' => 'Doğrulama kodu hatalı. Kalan deneme: '.(5 - $i).'.']);
        }

        $this->post($this->url("{$registration->uuid}/dogrula"), ['code' => $wrong])
            ->assertRedirect($this->url("{$registration->uuid}/durum"));

        $this->assertSame(RegistrationStatus::Expired, $registration->fresh()->status);

        // Doğru kod artık işe yaramaz.
        $this->post($this->url("{$registration->uuid}/dogrula"), ['code' => $code]);
        $this->assertSame(0, Tenant::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_expired_code_is_rejected_and_resend_issues_a_new_one(): void
    {
        Mail::fake();
        Queue::fake();
        $this->addProvisioningServer();

        [$registration, $code] = $this->submitAndCaptureCode();

        $this->travel(16)->minutes();

        $this->post($this->url("{$registration->uuid}/dogrula"), ['code' => $code])
            ->assertSessionHasErrors(['code' => 'Doğrulama kodunun süresi doldu. Yeni kod isteyin.']);

        $this->post($this->url("{$registration->uuid}/kodu-yeniden-gonder"))->assertSessionHas('status');
        Mail::assertQueued(RegistrationCodeMail::class, 2);
    }

    public function test_verification_requires_the_same_browser_session(): void
    {
        Mail::fake();
        $this->addProvisioningServer();

        [$registration, $code] = $this->submitAndCaptureCode();

        $this->flushSession();

        $this->get($this->url("{$registration->uuid}/dogrula"))->assertNotFound();
        $this->post($this->url("{$registration->uuid}/dogrula"), ['code' => $code])->assertNotFound();
        $this->get($this->url("{$registration->uuid}/durum"))->assertNotFound();
    }

    public function test_validation_rejects_taken_reserved_and_pending_subdomains_and_requires_consent(): void
    {
        Mail::fake();
        Queue::fake();
        $this->addProvisioningServer();

        $this->post($this->url(), $this->formData(['subdomain' => 'admin']))->assertSessionHasErrors('subdomain');
        $this->post($this->url(), $this->formData(['terms' => null, 'kvkk' => null]))->assertSessionHasErrors(['terms', 'kvkk']);

        $this->submitAndCaptureCode(['subdomain' => 'bekleyen']);
        $this->post($this->url(), $this->formData(['subdomain' => 'bekleyen']))
            ->assertSessionHasErrors(['subdomain' => 'Bu alt alan adı için bekleyen bir kayıt var.']);

        app(TenantProvisioner::class)->start($this->provisioningRequest(['subdomain' => 'alinmis']));
        $this->post($this->url(), $this->formData(['subdomain' => 'alinmis']))
            ->assertSessionHasErrors(['subdomain' => 'Bu alt alan adı kullanımda.']);
    }

    public function test_submissions_are_rate_limited_per_ip(): void
    {
        Mail::fake();
        config(['platform.registration.max_requests_per_hour' => 2]);

        $this->post($this->url(), $this->formData(['subdomain' => 'limit1']))->assertRedirect();
        $this->post($this->url(), $this->formData(['subdomain' => 'limit2']))->assertRedirect();
        $this->post($this->url(), $this->formData(['subdomain' => 'limit3']))->assertSessionHasErrors('email');

        $this->assertSame(2, RegistrationRequest::query()->count());
    }

    public function test_turnstile_failure_blocks_submission(): void
    {
        Mail::fake();
        config(['platform.turnstile.secret_key' => 'gizli', 'platform.turnstile.site_key' => 'site']);
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()
            ->push(['success' => false])
            ->push(['success' => true])]);

        $this->get($this->url())->assertOk()->assertSee('cf-turnstile', false);

        $this->post($this->url(), $this->formData(['cf-turnstile-response' => 'gecersiz']))
            ->assertSessionHasErrors('captcha');
        $this->assertSame(0, RegistrationRequest::query()->count());
        Http::assertSent(fn ($request) => $request['secret'] === 'gizli' && $request['response'] === 'gecersiz');

        $this->post($this->url(), $this->formData(['cf-turnstile-response' => 'gecerli']))->assertRedirect();
        $this->assertSame(1, RegistrationRequest::query()->count());
    }
}
