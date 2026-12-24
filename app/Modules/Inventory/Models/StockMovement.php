<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\Employee;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stok hareket defteri satırı. Değiştirilemez ve silinemez (veritabanı tetikleyicisi); düzeltme ters kayıtla yapılır.
 *
 * @property MovementType $movement_type
 */
class StockMovement extends TenantModel
{
    public const UPDATED_AT = null;

    protected $table = 'stock_movements';

    protected $guarded = ['id'];

    protected $hidden = ['unit_cost', 'total_cost', 'average_cost_after'];

    protected function casts(): array
    {
        return [
            'movement_type' => MovementType::class,
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'total_cost' => 'decimal:2',
            'balance_after' => 'decimal:3',
            'average_cost_after' => 'decimal:4',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by')->withTrashed();
    }
}
