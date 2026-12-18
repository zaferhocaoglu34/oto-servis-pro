<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\NumberSequence;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * İşletme numara sayaçları (müşteri no, servis takip no, tahsilat no…).
 * Master SequenceGenerator ile aynı yöntem: satır kilidi kilitli bölümün dışında oluşturulur,
 * artırma SELECT … FOR UPDATE ile yapılır; eşzamanlı isteklerde numara çakışmaz ve boşluk oluşmaz.
 */
class TenantSequenceGenerator
{
    public function next(string $key, string $period = ''): int
    {
        $this->ensureRowExists($key, $period);

        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($key, $period): int {
            $sequence = NumberSequence::query()
                ->where('key', $key)
                ->where('period', $period)
                ->lockForUpdate()
                ->firstOrFail();

            $sequence->last_value = $sequence->last_value + 1;
            $sequence->save();

            return $sequence->last_value;
        }, attempts: 5);
    }

    /** Biçimlendirilmiş numara, örn. formatted('service_order', 'S2026-', 6, '2026') → S2026-000123. */
    public function formatted(string $key, string $prefix, int $padLength, string $period = ''): string
    {
        return $prefix.str_pad((string) $this->next($key, $period), $padLength, '0', STR_PAD_LEFT);
    }

    private function ensureRowExists(string $key, string $period): void
    {
        if (NumberSequence::query()->where('key', $key)->where('period', $period)->exists()) {
            return;
        }

        try {
            NumberSequence::query()->insertOrIgnore([
                'key' => $key,
                'period' => $period,
                'last_value' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            // Satır aynı anda başka bir istekte oluşturulduysa sorun yok.
        }
    }
}
