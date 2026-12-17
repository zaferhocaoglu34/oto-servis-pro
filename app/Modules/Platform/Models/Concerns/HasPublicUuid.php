<?php

namespace App\Modules\Platform\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Dışarıya (URL, API) açılan kayıtlara tahmin edilemez bir uuid verir.
 * Sıralı iç kimlik (id) hiçbir zaman dışarı verilmez.
 */
trait HasPublicUuid
{
    public static function bootHasPublicUuid(): void
    {
        static::creating(function ($model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid7();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
