<?php

namespace Tests\Feature\Admin;

use App\Modules\Platform\Models\PlatformAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreatePlatformAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_admin_with_strong_password(): void
    {
        $this->artisan('platform:create-admin', ['email' => 'Yonetici@Example.test', '--name' => 'Yönetici'])
            ->expectsQuestion('Şifre (en az 12 karakter, harf, rakam ve sembol)', 'Cok-Guclu-Sifre-2026!')
            ->assertSuccessful();

        $admin = PlatformAdmin::query()->where('email', 'yonetici@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Cok-Guclu-Sifre-2026!', $admin->password));
        $this->assertFalse($admin->hasConfirmedTwoFactor());
    }

    public function test_rejects_weak_password(): void
    {
        $this->artisan('platform:create-admin', ['email' => 'yonetici@example.test', '--name' => 'Yönetici'])
            ->expectsQuestion('Şifre (en az 12 karakter, harf, rakam ve sembol)', '123456')
            ->assertFailed();

        $this->assertSame(0, PlatformAdmin::query()->count());
    }

    public function test_rejects_duplicate_email(): void
    {
        PlatformAdmin::query()->create(['name' => 'A', 'email' => 'yonetici@example.test', 'password' => 'x', 'is_active' => true]);

        $this->artisan('platform:create-admin', ['email' => 'yonetici@example.test', '--name' => 'B', '--generate-password' => true])
            ->assertFailed();
    }
}
