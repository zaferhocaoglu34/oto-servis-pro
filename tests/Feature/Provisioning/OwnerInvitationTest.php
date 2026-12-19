<?php

namespace Tests\Feature\Provisioning;

use App\Modules\Platform\Enums\MembershipStatus;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Models\UserTenantMembership;
use App\Modules\Provisioning\Mail\TenantReadyMail;
use App\Modules\Provisioning\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Support\InteractsWithProvisioning;
use Tests\TestCase;

class OwnerInvitationTest extends TestCase
{
    use InteractsWithProvisioning;
    use RefreshDatabase;

    private function provisionAndGetInvitationUrl(string $subdomain): string
    {
        Mail::fake();
        $this->addProvisioningServer();
        app(TenantProvisioner::class)->start($this->provisioningRequest(['subdomain' => $subdomain]));

        $url = null;
        Mail::assertSent(TenantReadyMail::class, function (TenantReadyMail $mail) use (&$url): bool {
            $url = $mail->invitationUrl;

            return true;
        });

        return (string) $url;
    }

    public function test_owner_sets_password_once_via_invitation_link(): void
    {
        $url = $this->provisionAndGetInvitationUrl('davet');
        $this->assertStringStartsWith('http://davet.'.config('platform.domain').'/davet/', $url);

        $this->get($url)->assertOk()->assertSee('Parolanızı belirleyin')->assertSee('ayse@davet.example.test');

        $this->post($url, ['password' => 'zayif', 'password_confirmation' => 'zayif'])->assertSessionHasErrors('password');

        $this->post($url, ['password' => 'Yeni-Parola-2026', 'password_confirmation' => 'Yeni-Parola-2026'])
            ->assertOk()->assertSee('Parolanız kaydedildi');

        $user = User::query()->where('email', 'ayse@davet.example.test')->sole();
        $this->assertTrue(Hash::check('Yeni-Parola-2026', $user->password));
        $this->assertNotNull($user->email_verified_at);

        $membership = UserTenantMembership::query()->where('user_id', $user->id)->sole();
        $this->assertSame(MembershipStatus::Active, $membership->status);
        $this->assertNull($membership->invitation_token_hash);

        $audit = AuditLog::query()->where('event', 'tenant.invitation_accepted')->sole();
        $this->assertStringNotContainsString('Yeni-Parola-2026', json_encode($audit->getAttributes()));

        // Bağlantı tek kullanımlıktır.
        $this->get($url)->assertOk()->assertSee('geçersiz ya da süresi dolmuş');
    }

    public function test_invitation_is_bound_to_its_tenant_subdomain_and_expires(): void
    {
        $url = $this->provisionAndGetInvitationUrl('sahip');

        // Var olmayan işletme adresi: 404.
        $this->get(str_replace('://sahip.', '://yokboyle.', $url))->assertNotFound();

        // Başka (gerçek) bir işletmenin adresinde bağlantı geçersizdir.
        app(TenantProvisioner::class)->start($this->provisioningRequest(['subdomain' => 'baska']));
        $foreign = str_replace('://sahip.', '://baska.', $url);
        $this->get($foreign)->assertOk()->assertSee('geçersiz ya da süresi dolmuş');
        $this->post($foreign, ['password' => 'Yeni-Parola-2026', 'password_confirmation' => 'Yeni-Parola-2026']);
        $sahip = UserTenantMembership::query()->whereHas('user', fn ($q) => $q->where('email', 'ayse@sahip.example.test'))->sole();
        $this->assertSame(MembershipStatus::Invited, $sahip->status);

        $this->travel(49)->hours();
        $this->get($url)->assertOk()->assertSee('geçersiz ya da süresi dolmuş');
    }
}
