<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ödeme sağlayıcısındaki kayıtlı kart referansı. Kartın kendisi saklanmaz.
 */
class PaymentMethod extends MasterModel
{
    protected $table = 'payment_methods';

    protected $fillable = [
        'tenant_id',
        'provider',
        'provider_token',
        'card_brand',
        'last_four',
        'expires_month',
        'expires_year',
        'is_default',
    ];

    protected $hidden = [
        'provider_token',
    ];

    protected function casts(): array
    {
        return [
            'provider_token' => 'encrypted',
            'is_default' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
