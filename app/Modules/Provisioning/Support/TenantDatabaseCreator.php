<?php

namespace App\Modules\Provisioning\Support;

use App\Modules\Platform\Models\DatabaseServer;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * İşletme veritabanını ve ona özel MySQL kullanıcısını oluşturur.
 *
 * Sunucunun kurulum hesabı yalnızca burada ve migration sırasında kullanılır. Oluşturulan
 * kullanıcıya yalnızca kendi veritabanında SELECT, INSERT, UPDATE, DELETE yetkisi verilir.
 * Tüm komutlar tekrar çalıştırılabilir: var olan veritabanı ve kullanıcı korunur, parola
 * kayıtlı değere eşitlenir.
 */
class TenantDatabaseCreator
{
    /** Veritabanı ve kullanıcı adları: yapılandırılmış önek + 6 hane (örn. servis_000001, ts_000001). */
    public static function databaseName(string $number): string
    {
        return self::prefix('database_prefix', 'servis_').$number;
    }

    public static function username(string $number): string
    {
        return self::prefix('user_prefix', 'ts_').$number;
    }

    public function ensure(DatabaseServer $server, string $database, string $username, string $password): void
    {
        $this->assertSafeName($database, '/^'.preg_quote(self::prefix('database_prefix', 'servis_'), '/').'\d{6}$/');
        $this->assertSafeName($username, '/^'.preg_quote(self::prefix('user_prefix', 'ts_'), '/').'\d{6}$/');

        $host = (string) config('platform.tenant_database.user_host', '%');
        $connection = $this->connect($server);

        try {
            $pdo = $connection->getPdo();
            $quotedPassword = $pdo->quote($password);
            $quotedHost = $pdo->quote($host);
            $account = "'{$username}'@{$quotedHost}";

            $connection->statement("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_tr_0900_ai_ci");
            $connection->unprepared("CREATE USER IF NOT EXISTS {$account} IDENTIFIED BY {$quotedPassword}");
            $connection->unprepared("ALTER USER {$account} IDENTIFIED BY {$quotedPassword}");
            $connection->statement("GRANT SELECT, INSERT, UPDATE, DELETE ON `{$database}`.* TO {$account}");
        } finally {
            $connection->disconnect();
            DB::purge($connection->getName());
        }
    }

    public function databaseExists(DatabaseServer $server, string $database): bool
    {
        $connection = $this->connect($server);

        try {
            return $connection->selectOne('SELECT 1 AS found FROM information_schema.schemata WHERE schema_name = ?', [$database]) !== null;
        } finally {
            $connection->disconnect();
            DB::purge($connection->getName());
        }
    }

    /**
     * Kurulum hesabıyla bağlanıp sunucu sürümünü döndürür (sunucu eklenirken bağlantı testi).
     */
    public function serverVersion(DatabaseServer $server): string
    {
        $connection = $this->connect($server);

        try {
            return (string) $connection->selectOne('SELECT VERSION() AS v')->v;
        } finally {
            $connection->disconnect();
            DB::purge($connection->getName());
        }
    }

    private function connect(DatabaseServer $server): Connection
    {
        $name = 'provisioning_server_'.$server->getKey();

        config(["database.connections.{$name}" => array_merge(config('database.connections.master'), [
            'host' => $server->host,
            'port' => $server->port,
            'database' => null,
            'username' => $server->provisioner_username,
            'password' => $server->provisioner_password,
        ])]);

        return DB::connection($name);
    }

    private static function prefix(string $key, string $default): string
    {
        $prefix = (string) config("platform.tenant_database.{$key}", $default);

        if (preg_match('/^[a-z][a-z0-9_]{0,15}$/', $prefix) !== 1) {
            throw new InvalidArgumentException("Geçersiz işletme veritabanı öneki: {$prefix}");
        }

        return $prefix;
    }

    private function assertSafeName(string $value, string $pattern): void
    {
        if (preg_match($pattern, $value) !== 1) {
            throw new InvalidArgumentException("Geçersiz veritabanı nesnesi adı: {$value}");
        }
    }
}
