<?php

namespace App\Modules\Service\Models;

use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Müşteri takip bağlantısı (Aşama 9). Kayıtlar yalnız ServiceTracking üzerinden değişir.
 *
 * @property string $token
 * @property Carbon|null $revoked_at
 */
class ServiceTrackingLink extends TenantModel
{
    protected $table = 'service_tracking_links';

    protected $guarded = ['id'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ServiceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }
}
