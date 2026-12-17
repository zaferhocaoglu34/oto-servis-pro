<?php

namespace App\Modules\Platform\Console;

use App\Modules\Platform\Enums\PlatformAdminRole;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\Support\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Süper admin hesabı oluşturur. Şifre kodda veya komut geçmişinde yer almaz:
 * ya etkileşimli sorulur ya da rastgele üretilip yalnızca bir kez ekrana yazılır.
 * İki adımlı doğrulama ilk girişte zorunlu olarak kurulur.
 */
class CreatePlatformAdminCommand extends Command
{
    protected $signature = 'platform:create-admin
        {email : Yöneticinin e-posta adresi}
        {--name= : Ad soyad}
        {--generate-password : Şifreyi sormak yerine güçlü bir şifre üret}';

    protected $description = 'Süper admin hesabı oluşturur';

    public function handle(AuditLogger $audit): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $name = (string) ($this->option('name') ?: $this->ask('Ad soyad'));

        $password = $this->option('generate-password')
            ? Str::password(20)
            : (string) $this->secret('Şifre (en az 12 karakter, harf, rakam ve sembol)');

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            [
                'email' => ['required', 'email', 'max:191', 'unique:master.platform_admins,email'],
                'name' => ['required', 'string', 'max:150'],
                'password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()->symbols()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $admin = PlatformAdmin::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => PlatformAdminRole::SuperAdmin,
            'is_active' => true,
        ]);

        $audit->log('platform_admin.created', null, $admin, ['email' => $email]);

        $this->info("Süper admin oluşturuldu: {$email}");
        if ($this->option('generate-password')) {
            $this->warn('Üretilen şifre (yalnızca şimdi gösteriliyor): '.$password);
        }
        $this->line('İlk girişte iki adımlı doğrulama kurulumu istenecek.');

        return self::SUCCESS;
    }
}
