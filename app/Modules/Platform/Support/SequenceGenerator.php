<?php

namespace App\Modules\Platform\Support;

use App\Modules\Platform\Models\MasterSequence;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Master numara sayaçları (işletme kodu, destek talebi no, fatura no).
 * Sayaç satırı SELECT … FOR UPDATE ile kilitlenir; eşzamanlı iki istekte numara çakışmaz.
 * Çağıran bir transaction içindeyse kilit o transaction bitene kadar tutulur, böylece
 * numara ancak kaydın kendisiyle birlikte kesinleşir.
 */
class SequenceGenerator
{
    public function next(string $key, string $period = ''): int
    {
        // Sayaç satırı yoksa kilitli bölümün dışında oluşturulur. INSERT ile FOR UPDATE aynı
        // transaction'da yapılırsa eşzamanlı isteklerde boşluk kilitleri (gap lock) kilitlenmeye yol açar.
        $this->ensureRowExists($key, $period);

        return DB::connection('master')->transaction(function () use ($key, $period): int {
            $sequence = MasterSequence::query()
                ->where('key', $key)
                ->where('period', $period)
                ->lockForUpdate()
                ->firstOrFail();

            $sequence->last_value = $sequence->last_value + 1;
            $sequence->save();

            return $sequence->last_value;
        }, attempts: 5);
    }

    /** Biçimlendirilmiş numara üretir, örn. formatted('tenant', 'T', 6) → T000123. */
    public function formatted(string $key, string $prefix, int $padLength, string $period = ''): string
    {
        return $prefix.str_pad((string) $this->next($key, $period), $padLength, '0', STR_PAD_LEFT);
    }

    private function ensureRowExists(string $key, string $period): void
    {
        $exists = MasterSequence::query()->where('key', $key)->where('period', $period)->exists();

        if ($exists) {
            return;
        }

        try {
            MasterSequence::query()->insertOrIgnore([
                'key' => $key,
                'period' => $period,
                'last_value' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            // Satır başka bir istek tarafından aynı anda oluşturulduysa sorun yok.
        }
    }
}
