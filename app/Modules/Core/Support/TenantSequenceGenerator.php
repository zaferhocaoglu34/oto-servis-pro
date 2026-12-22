<?php

namespace App\Modules\Core\Support;

use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * İşletme numara sayaçları (müşteri no, servis takip no, tahsilat no…).
 *
 * Artırma tek bir "INSERT … ON DUPLICATE KEY UPDATE" komutudur: satır varsa yalnız o satıra özel kilit
 * alınır ve değer artırılır; dış bir iş transaction'ı içinde çağrılırsa kilit o transaction bitene kadar
 * tutulur, transaction geri alınırsa artırma da geri alınır (numarada boşluk ve tekrar olmaz).
 *
 * Kural: sayaç satırı iş transaction'ı açılmadan önce var olmalıdır. Satır yokken iki transaction aynı
 * anda farklı yeni sayaç satırları eklerse InnoDB boşluk kilitleri yüzünden kilitlenir (deadlock).
 * Sabit sayaçlar işletme kurulumunda oluşturulur; yıllık sayaçlar için çağıran taraf transaction'dan
 * önce ensure() (DocumentNumbers::prepare) çağırır.
 */
class TenantSequenceGenerator
{
    public function next(string $key, string $period = ''): int
    {
        $connection = DB::connection(TenantContext::CONNECTION);
        $now = now()->format('Y-m-d H:i:s');

        // Etkilenen satır: 1 = yeni satır eklendi (değer 1), 2 = artırıldı (değer LAST_INSERT_ID()).
        $affected = $connection->affectingStatement(
            'INSERT INTO `number_sequences` (`key`, `period`, `last_value`, `created_at`, `updated_at`) VALUES (?, ?, 1, ?, ?) '
            .'ON DUPLICATE KEY UPDATE `last_value` = LAST_INSERT_ID(`last_value` + 1), `updated_at` = VALUES(`updated_at`)',
            [$key, $period, $now, $now],
        );

        if ($affected === 1) {
            return 1;
        }

        return (int) $connection->selectOne('SELECT LAST_INSERT_ID() AS `value`')->value;
    }

    /** Biçimlendirilmiş numara, örn. formatted('service_order', 'S2026-', 6, '2026') → S2026-000123. */
    public function formatted(string $key, string $prefix, int $padLength, string $period = ''): string
    {
        return $prefix.str_pad((string) $this->next($key, $period), $padLength, '0', STR_PAD_LEFT);
    }

    /** Sayaç satırını, yoksa, kendi başına (autocommit) oluşturur. Açık transaction içinde çağrılamaz. */
    public function ensure(string $key, string $period = ''): void
    {
        $connection = DB::connection(TenantContext::CONNECTION);

        if ($connection->transactionLevel() > 0) {
            throw new LogicException("Sayaç satırı ({$key}) iş transaction'ı açılmadan önce hazırlanmalıdır.");
        }

        if ($connection->table('number_sequences')->where('key', $key)->where('period', $period)->exists()) {
            return;
        }

        $connection->table('number_sequences')->insertOrIgnore([
            'key' => $key, 'period' => $period, 'last_value' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
