<?php

namespace Tests\Feature\Admin;

use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\PlatformAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Guclu-Sifre-2026!';

    private function makeAdmin(array $attributes = [], bool $withTwoFactor = false): PlatformAdmin
    {
        $admin = PlatformAdmin::query()->create(array_merge([
            'name' => 'Test Admin',
            'email' => 'admin@example.test',
            'password' => self::PASSWORD,
            'is_active' => true,
        ], $attributes));

        if ($withTwoFactor) {
            $admin->forceFill([
                'two_factor_secret' => app(Google2FA::class)->generateSecretKey(32),
                'two_factor_recovery_codes' => ['AAAAA-BBBBB', 'CCCCC-DDDDD'],
                'two_factor_confirmed_at' => now(),
            ])->save();
        }

        return $admin->fresh();
    }

    private function currentCode(string $secret): string
    {
        return app(Google2FA::class)->getCurrentOtp($secret);
    }

    private function passFirstStep(): void
    {
        $this->post($this->adminUrl('login'), ['email' => 'admin@example.test', 'password' => self::PASSWORD]);
    }

    public function test_login_page_is_served_only_on_admin_domain(): void
    {
        $this->get($this->adminUrl('login'))->assertOk()->assertSee('Şifre');
        $this->get('http://firma.otoservispro.test/login')->assertNotFound();
    }

    public function test_dashboard_requires_authentication(): void
    {
        $this->get($this->adminUrl('/'))->assertRedirect($this->adminUrl('login'));
    }

    public function test_wrong_password_is_rejected_counted_and_audited(): void
    {
        $admin = $this->makeAdmin();

        $this->post($this->adminUrl('login'), ['email' => 'admin@example.test', 'password' => 'yanlis'])
            ->assertSessionHasErrors('email');

        $this->assertGuest('admin');
        $this->assertSame(1, $admin->fresh()->failed_login_count);
        $this->assertTrue(AuditLog::query()->where('event', 'auth.admin_login_failed')->exists());
    }

    public function test_account_is_locked_after_too_many_failures(): void
    {
        $admin = $this->makeAdmin();

        for ($i = 0; $i < 5; $i++) {
            $this->post($this->adminUrl('login'), ['email' => 'admin@example.test', 'password' => 'yanlis']);
        }

        $this->assertTrue($admin->fresh()->isLocked());

        // Doğru şifre de kilit süresince kabul edilmez.
        $this->post($this->adminUrl('login'), ['email' => 'admin@example.test', 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email');
        $this->assertGuest('admin');
        $this->assertTrue(AuditLog::query()->where('event', 'auth.admin_locked')->exists());
    }

    public function test_correct_password_does_not_log_in_without_two_factor(): void
    {
        $this->makeAdmin();

        $this->post($this->adminUrl('login'), ['email' => 'admin@example.test', 'password' => self::PASSWORD])
            ->assertRedirect($this->adminUrl('two-factor/setup'));

        $this->assertGuest('admin');
        $this->get($this->adminUrl('/'))->assertRedirect($this->adminUrl('login'));
    }

    public function test_first_login_sets_up_two_factor_and_shows_recovery_codes_once(): void
    {
        $admin = $this->makeAdmin();
        $this->passFirstStep();

        $this->get($this->adminUrl('two-factor/setup'))->assertOk()->assertSee('<svg', false);
        $secret = session('admin_2fa.setup_secret');

        $this->post($this->adminUrl('two-factor/setup'), ['code' => $this->currentCode($secret)])
            ->assertOk()
            ->assertSee('Kurtarma kodları');

        $admin->refresh();
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertTrue($admin->hasConfirmedTwoFactor());
        $this->assertCount(8, $admin->two_factor_recovery_codes);
        $this->get($this->adminUrl('/'))->assertOk()->assertSee('Genel bakış');
    }

    public function test_two_factor_setup_rejects_wrong_code(): void
    {
        $this->makeAdmin();
        $this->passFirstStep();
        $this->get($this->adminUrl('two-factor/setup'));

        $this->post($this->adminUrl('two-factor/setup'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest('admin');
    }

    public function test_admin_with_two_factor_logs_in_with_valid_code(): void
    {
        $admin = $this->makeAdmin(withTwoFactor: true);

        $this->post($this->adminUrl('login'), ['email' => 'admin@example.test', 'password' => self::PASSWORD])
            ->assertRedirect($this->adminUrl('two-factor'));

        $this->post($this->adminUrl('two-factor'), ['code' => $this->currentCode($admin->two_factor_secret)])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertNotNull($admin->fresh()->last_login_at);
        $this->assertTrue(AuditLog::query()->where('event', 'auth.admin_login')->exists());
    }

    public function test_same_two_factor_code_cannot_be_used_twice(): void
    {
        $admin = $this->makeAdmin(withTwoFactor: true);
        $code = $this->currentCode($admin->two_factor_secret);

        $this->passFirstStep();
        $this->post($this->adminUrl('two-factor'), ['code' => $code]);
        $this->post($this->adminUrl('logout'));

        $this->passFirstStep();
        $this->post($this->adminUrl('two-factor'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest('admin');
    }

    public function test_recovery_code_works_only_once(): void
    {
        $admin = $this->makeAdmin(withTwoFactor: true);

        $this->passFirstStep();
        $this->post($this->adminUrl('two-factor'), ['recovery_code' => 'aaaaa-bbbbb'])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertSame(['CCCCC-DDDDD'], $admin->fresh()->two_factor_recovery_codes);

        $this->post($this->adminUrl('logout'));
        $this->passFirstStep();
        $this->post($this->adminUrl('two-factor'), ['recovery_code' => 'AAAAA-BBBBB'])->assertSessionHasErrors('code');
        $this->assertGuest('admin');
    }

    public function test_login_from_disallowed_ip_is_refused(): void
    {
        $this->makeAdmin(['allowed_ips' => ['10.1.1.1']], withTwoFactor: true);

        $this->post($this->adminUrl('login'), ['email' => 'admin@example.test', 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email');

        $this->assertTrue(AuditLog::query()->where('event', 'auth.admin_ip_denied')->exists());
    }

    public function test_session_is_revoked_when_admin_is_deactivated(): void
    {
        $admin = $this->makeAdmin(withTwoFactor: true);
        $this->actingAs($admin, 'admin')->get($this->adminUrl('/'))->assertOk();

        $admin->forceFill(['is_active' => false])->save();

        $this->get($this->adminUrl('/'))->assertRedirect($this->adminUrl('login'));
        $this->assertGuest('admin');
    }

    public function test_pending_two_factor_step_expires(): void
    {
        $this->makeAdmin(withTwoFactor: true);
        $this->passFirstStep();

        $this->travel(11)->minutes();

        $this->get($this->adminUrl('two-factor'))->assertRedirect($this->adminUrl('login'));
    }

    public function test_logout_ends_admin_session(): void
    {
        $admin = $this->makeAdmin(withTwoFactor: true);

        $this->actingAs($admin, 'admin')->post($this->adminUrl('logout'))->assertRedirect($this->adminUrl('login'));
        $this->assertGuest('admin');
    }
}
