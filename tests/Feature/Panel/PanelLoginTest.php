<?php

namespace Tests\Feature\Panel;

use App\Modules\Core\Enums\SettingType;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Panel\Mail\PasswordResetMail;
use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\UserTenantMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\InteractsWithPanel;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

class PanelLoginTest extends TestCase
{
    use InteractsWithPanel;
    use InteractsWithProvisioning;
    use RefreshDatabase;

    public function test_owner_logs_in_and_sees_dashboard_menu_and_trial(): void
    {
        $tenant = $this->provisionTenant('girisoto');

        $this->get($this->panelUrl($tenant))->assertRedirect($this->panelUrl($tenant, 'giris'));
        $this->get($this->panelUrl($tenant, 'giris'))->assertOk()->assertSee('Giriş yap')->assertSee($tenant->display_name);

        $this->panelLogin($tenant, 'ayse@girisoto.example.test', self::OWNER_PASSWORD)->assertRedirect($this->panelUrl($tenant));

        $this->get($this->panelUrl($tenant))
            ->assertOk()
            ->assertSee('Hoş geldiniz, Ayşe')
            ->assertSee('Personel')
            ->assertSee('Raporlar')
            ->assertDontSee('Yakında')
            ->assertSee('Deneme süreniz');

        $this->assertTrue($this->inTenant($tenant, fn () => ActivityLog::query()->where('event', 'auth.login')->exists()));
        $this->assertNotNull($this->ownerOf($tenant)->last_login_at);

        $this->post($this->panelUrl($tenant, 'cikis'))->assertRedirect($this->panelUrl($tenant, 'giris'));
        $this->get($this->panelUrl($tenant))->assertRedirect($this->panelUrl($tenant, 'giris'));
    }

    public function test_wrong_password_is_counted_and_locks_account(): void
    {
        $tenant = $this->provisionTenant('kilitoto');
        $email = 'ayse@kilitoto.example.test';

        for ($i = 0; $i < 4; $i++) {
            $this->panelLogin($tenant, $email, 'yanlis')->assertSessionHasErrors(['email' => 'E-posta veya parola hatalı.']);
        }

        $this->panelLogin($tenant, $email, 'yanlis');
        $this->assertNotNull($this->ownerOf($tenant)->locked_until);
        $this->assertTrue(AuditLog::query()->where('event', 'auth.user_locked')->exists());

        $this->panelLogin($tenant, $email, self::OWNER_PASSWORD)
            ->assertSessionHasErrors(['email' => 'Çok fazla hatalı deneme yapıldı. Lütfen daha sonra tekrar deneyin.']);

        $this->travel(16)->minutes();
        $this->panelLogin($tenant, $email, self::OWNER_PASSWORD)->assertRedirect($this->panelUrl($tenant));
    }

    public function test_access_rules_membership_technician_and_suspension(): void
    {
        $tenant = $this->provisionTenant('kuraloto');
        $this->addStaff($tenant, 'danisman@kuraloto.example.test', ['servis_danismani']);
        $this->addStaff($tenant, 'tekniker@kuraloto.example.test', ['teknisyen'], technician: true);

        // Teknisyen girişi varsayılan kapalı.
        $this->panelLogin($tenant, 'tekniker@kuraloto.example.test', self::STAFF_PASSWORD)
            ->assertSessionHasErrors(['email' => 'Teknisyen girişi bu işletmede kapalı.']);

        $this->inTenant($tenant, fn () => app(TenantSettings::class)->set(TenantSettings::TECHNICIAN_LOGIN, true, SettingType::Boolean, null));
        $this->panelLogin($tenant, 'tekniker@kuraloto.example.test', self::STAFF_PASSWORD)->assertRedirect($this->panelUrl($tenant));
        // Teknisyen yönetim ekranlarını göremez.
        $this->get($this->panelUrl($tenant))->assertOk()->assertDontSee('Personel</a>', false);
        $this->get($this->panelUrl($tenant, 'yonetim/personel'))->assertForbidden();
        $this->post($this->panelUrl($tenant, 'cikis'));

        // Askıdaki işletme: personel giremez, sahip salt okunur girer.
        $tenant->forceFill(['status' => TenantStatus::Suspended])->save();

        $this->panelLogin($tenant, 'danisman@kuraloto.example.test', self::STAFF_PASSWORD)
            ->assertSessionHasErrors(['email' => 'İşletme hesabı askıya alındı. Yalnızca işletme sahibi giriş yapabilir.']);

        $this->panelLogin($tenant, 'ayse@kuraloto.example.test', self::OWNER_PASSWORD)->assertRedirect($this->panelUrl($tenant));
        $this->get($this->panelUrl($tenant))->assertOk()->assertSee('Panel salt okunur');
        $this->put($this->panelUrl($tenant, 'profil'), ['name' => 'Değişmesin'])->assertForbidden();
    }

    public function test_disabled_membership_drops_open_session(): void
    {
        $tenant = $this->provisionTenant('dusenoto');
        $user = $this->addStaff($tenant, 'danisman@dusenoto.example.test', ['servis_danismani']);

        $this->panelLogin($tenant, $user->email, self::STAFF_PASSWORD)->assertRedirect($this->panelUrl($tenant));
        $this->get($this->panelUrl($tenant))->assertOk();

        UserTenantMembership::query()->where('user_id', $user->id)->update(['status' => MembershipStatus::Disabled]);

        $this->get($this->panelUrl($tenant))->assertRedirect($this->panelUrl($tenant, 'giris'));
        $this->assertGuest('web');
    }

    public function test_two_factor_challenge_and_enforcement(): void
    {
        $tenant = $this->provisionTenant('ikiadim');
        $owner = $this->ownerOf($tenant);
        $engine = app(Google2FA::class);

        // Zorunluluk açıkken kurulumsuz kullanıcı yalnızca kurulum sayfasına gidebilir.
        $this->inTenant($tenant, fn () => app(TenantSettings::class)->set(TenantSettings::REQUIRE_TWO_FACTOR, true, SettingType::Boolean, null));
        $this->panelLogin($tenant, $owner->email, self::OWNER_PASSWORD);
        $this->get($this->panelUrl($tenant))->assertRedirect($this->panelUrl($tenant, 'profil/iki-adimli'));
        $this->get($this->panelUrl($tenant, 'profil/iki-adimli'))->assertOk()->assertSee('Elle giriş anahtarı');

        $secret = session('panel_2fa.setup_secret');
        $this->post($this->panelUrl($tenant, 'profil/iki-adimli'), ['code' => $engine->getCurrentOtp($secret)])
            ->assertRedirect($this->panelUrl($tenant, 'profil/iki-adimli'));
        $this->assertNotNull($owner->fresh()->two_factor_confirmed_at);
        $this->get($this->panelUrl($tenant))->assertOk();
        $this->post($this->panelUrl($tenant, 'cikis'));

        // Sonraki girişte parola yetmez, kod istenir.
        $this->travel(1)->minutes();
        $this->panelLogin($tenant, $owner->email, self::OWNER_PASSWORD)->assertRedirect($this->panelUrl($tenant, 'iki-adimli'));
        $this->assertGuest('web');
        $this->get($this->panelUrl($tenant))->assertRedirect($this->panelUrl($tenant, 'giris'));

        $this->post($this->panelUrl($tenant, 'iki-adimli'), ['code' => '000000'])->assertSessionHasErrors('code');
        // Kurulumda kullanılan zaman adımı tekrar kabul edilmez; bir sonraki adımın kodu (pencere içinde) kullanılır.
        $this->post($this->panelUrl($tenant, 'iki-adimli'), ['code' => $engine->oathTotp($secret, $engine->getTimestamp() + 1)])->assertRedirect($this->panelUrl($tenant));
        $this->assertAuthenticated('web');
    }

    public function test_password_reset_only_for_members_of_this_tenant(): void
    {
        $tenant = $this->provisionTenant('sifirla');
        $other = $this->provisionTenant('digerfirma');
        Mail::fake();

        $this->post($this->panelUrl($tenant, 'parola-sifirla'), ['email' => 'ayse@digerfirma.example.test'])
            ->assertSessionHas('status');
        $this->post($this->panelUrl($tenant, 'parola-sifirla'), ['email' => 'yok@example.test'])->assertSessionHas('status');
        Mail::assertNothingSent();

        $this->post($this->panelUrl($tenant, 'parola-sifirla'), ['email' => 'ayse@sifirla.example.test'])->assertSessionHas('status');

        $url = null;
        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use (&$url): bool {
            $url = $mail->url;

            return $mail->hasTo('ayse@sifirla.example.test');
        });
        $this->assertStringStartsWith($this->panelUrl($tenant, 'parola-sifirla/'), $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $token = basename((string) parse_url($url, PHP_URL_PATH));

        // Bağlantı başka işletmenin adresinde kullanılamaz.
        $this->post($this->panelUrl($other, 'parola-yenile'), [
            'token' => $token, 'email' => $query['email'], 'password' => 'Yeni-Parola-2026', 'password_confirmation' => 'Yeni-Parola-2026',
        ])->assertSessionHasErrors('email');

        $this->post($this->panelUrl($tenant, 'parola-yenile'), [
            'token' => $token, 'email' => $query['email'], 'password' => 'Yeni-Parola-2026', 'password_confirmation' => 'Yeni-Parola-2026',
        ])->assertRedirect($this->panelUrl($tenant, 'giris'));

        $this->assertTrue(Hash::check('Yeni-Parola-2026', $this->ownerOf($tenant)->password));
    }

    public function test_remember_me_issues_long_lived_cookie(): void
    {
        $tenant = $this->provisionTenant('hatirla');

        $response = $this->panelLogin($tenant, 'ayse@hatirla.example.test', self::OWNER_PASSWORD, remember: true);

        $cookie = collect($response->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(now()->addDays(14)->timestamp, $cookie->getExpiresTime(), 120);
        $this->assertNull($cookie->getDomain(), 'Çerez yalnızca bu işletmenin adresine ait olmalı.');
        $this->assertSame(120, (int) config('session.lifetime'));
    }

    public function test_preparing_unknown_and_purged_tenants(): void
    {
        $tenant = $this->provisionTenant('durumoto');

        $tenant->forceFill(['status' => TenantStatus::Provisioning])->save();
        $this->get($this->panelUrl($tenant, 'giris'))->assertStatus(503)->assertSee('Paneliniz hazırlanıyor');

        $tenant->forceFill(['status' => TenantStatus::Purged])->save();
        $this->get($this->panelUrl($tenant, 'giris'))->assertNotFound();

        $this->get('http://yokboyle.'.config('platform.domain').'/giris')->assertNotFound();
        $this->get('http://admin.'.config('platform.domain').'/giris')->assertNotFound();
    }
}
