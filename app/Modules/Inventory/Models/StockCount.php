<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\Employee;
use App\Modules\Inventory\Enums\StockCountStatus;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property StockCountStatus $status */
class StockCount extends TenantModel
{
    protected $table = 'stock_counts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => StockCountStatus::class, 'started_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    /** URL'de sıralı id yerine sayım numarası kullanılır. */
    public function getRouteKeyName(): string
    {
        return 'count_no';
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'completed_by')->withTrashed();
    }

    /** @return HasMany<StockCountItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StockCountItem::class);
    }
}
