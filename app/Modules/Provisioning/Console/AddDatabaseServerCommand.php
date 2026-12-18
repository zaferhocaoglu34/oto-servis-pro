<?php

namespace App\Modules\Provisioning\Console;

use App\Modules\Platform\Models\DatabaseServer;
use App\Modules\Platform\Support\AuditLogger;
use App\Modules\Provisioning\Support\TenantDatabaseCreator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * İşletme veritabanlarını barındıracak MySQL sunucusunu kaydeder.
 *
 * Kurulum hesabının parolası komut satırında verilmez: etkileşimli sorulur ya da --password-env
 * ile adı verilen ortam değişkeninden okunur. Kayıttan önce bağlantı denenir; parola master
 * veritabanında şifreli saklanır.
 */
class AddDatabaseServerCommand extends Command
{
    protected $signature = 'platform:add-database-server
        {name : Sunucunun kısa adı (örn. db-01)}
        {--host=127.0.0.1 : MySQL sunucu adresi}
        {--port=3306 : MySQL portu}
        {--username= : Veritabanı ve kullanıcı oluşturma yetkili kurulum hesabı}
        {--password-env= : Parolayı sormak yerine bu ortam değişkeninden oku}
        {--max-tenants=500 : Sunucuda barındırılacak en fazla işletme}';

    protected $description = 'İşletme veritabanı sunucusu ekler';

    public function handle(TenantDatabaseCreator $databases, AuditLogger $audit): int
    {
        $username = (string) ($this->option('username') ?: $this->ask('Kurulum hesabı kullanıcı adı'));
        $envName = $this->option('password-env');
        $password = $envName ? (string) getenv((string) $envName) : (string) $this->secret('Kurulum hesabı parolası');

        $data = [
            'name' => (string) $this->argument('name'),
            'host' => (string) $this->option('host'),
            'port' => (int) $this->option('port'),
            'provisioner_username' => $username,
            'provisioner_password' => $password,
            'max_tenants' => (int) $this->option('max-tenants'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9][a-z0-9-]*$/', 'unique:master.database_servers,name'],
            'host' => ['required', 'string', 'max:255'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'provisioner_username' => ['required', 'string', 'max:32'],
            'provisioner_password' => ['required', 'string'],
            'max_tenants' => ['required', 'integer', 'min:1'],
        ], [
            'provisioner_password.required' => 'Kurulum hesabı parolası boş olamaz.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $server = new DatabaseServer($data + ['accepting_new' => true, 'is_active' => true]);

        try {
            $version = $databases->serverVersion($server);
        } catch (Throwable $e) {
            $this->components->error('Sunucuya bağlanılamadı: '.str_replace($password, '[gizlendi]', $e->getMessage()));

            return self::FAILURE;
        }

        $server->save();

        $audit->log('database_server.created', null, $server, [
            'name' => $server->name,
            'host' => $server->host,
            'port' => $server->port,
            'max_tenants' => $server->max_tenants,
        ]);

        $this->components->info("Sunucu eklendi: {$server->name} (MySQL {$version})");

        return self::SUCCESS;
    }
}
