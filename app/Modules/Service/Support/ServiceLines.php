<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Inventory\Support\Quantity;
use App\Modules\Inventory\Support\ServiceStock;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Enums\LineType;
use App\Modules\Service\Models\LaborDefinition;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Servisin iş ve parça satırları (fiyatsız). Taslak satır silinebilir; onaylı satır yalnız iptal edilir.
 * Her işlem önce servis kaydını kilitler (sabit kilit sırası: servis → satır).
 */
class ServiceLines
{
    public const DEFAULT_VAT_SETTING = 'vergi.varsayilan_kdv_orani';

    public function __construct(
        private readonly ServiceStateMachine $machine,
        private readonly ActivityLogger $activity,
        private readonly TenantSettings $settings,
        private readonly ServiceStock $stock,
    ) {}

    /**
     * Parça satırı ürün kartına bağlanabilir (Aşama 7): açıklama ürün adı, birim ürün birimi olur; depo
     * servisin şubesinin deposudur (boşsa varsayılan depo). Stok satır onaylanınca düşer.
     *
     * @param  array{line_type: string, labor_definition_id?: int|null, product_id?: int|null, warehouse_id?: int|null, description?: string|null, quantity: string, technician_id?: int|null}  $data
     */
    public function add(ServiceOrder $order, array $data, Employee $actor): ServiceOrderItem
    {
        return DB::connection(TenantContext::CONNECTION)->transaction(function () use ($order, $data, $actor): ServiceOrderItem {
            $locked = $this->lockOpen($order);
            $type = LineType::from($data['line_type']);
            $definition = $type === LineType::Labor && ! empty($data['labor_definition_id'])
                ? LaborDefinition::query()->findOrFail((int) $data['labor_definition_id'])
                : null;

            if ($definition !== null && ! $definition->is_active) {
                throw new BusinessRuleViolation('Bu işçilik pasif; başka bir işçilik seçin.', 'labor_definition_id');
            }

            $product = null;
            $warehouseId = null;

            if ($type === LineType::Part && ! empty($data['product_id'])) {
                ['product' => $product, 'warehouse_id' => $warehouseId] = $this->stock->resolveForLine(
                    (int) $data['product_id'],
                    empty($data['warehouse_id']) ? null : (int) $data['warehouse_id'],
                    (int) $locked->branch_id,
                );
                $data['quantity'] = Quantity::positive($data['quantity'], $product->unit, 'quantity');
            }

            $description = trim((string) ($data['description'] ?? '')) ?: ($definition->name ?? $product->name ?? null);

            if ($description === null || $description === '') {
                throw new BusinessRuleViolation('Satır açıklaması yazın veya bir işçilik seçin.', 'description');
            }

            // Yalnız atanan servislerde çalışan teknisyenin eklediği satır kendisine atanır.
            $technicianId = ServicePermissions::manages($actor) ? ($data['technician_id'] ?? null) : $actor->id;

            $line = ServiceOrderItem::query()->create([
                'service_order_id' => $locked->id,
                'line_type' => $type,
                'labor_definition_id' => $definition?->id,
                'product_id' => $product?->id,
                'warehouse_id' => $warehouseId,
                'unit_id' => $product?->unit_id,
                'description' => mb_substr($description, 0, 255),
                'quantity' => $data['quantity'],
                // Fiyatlandırma Aşama 8'de; şemadaki zorunlu tutar alanları 0 yazılır.
                'unit_price' => '0',
                'vat_rate' => $definition !== null ? $definition->vat_rate : ($product !== null ? (string) $product->getRawOriginal('vat_rate') : (string) $this->settings->get(self::DEFAULT_VAT_SETTING, 20)),
                'price_includes_vat' => true,
                'line_subtotal' => '0',
                'line_vat' => '0',
                'line_total' => '0',
                'technician_id' => $technicianId,
                'status' => LineStatus::Draft,
                'sort_order' => (int) ServiceOrderItem::query()->where('service_order_id', $locked->id)->max('sort_order') + 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->activity->log('service.line_added', $locked, null, array_filter(['line_id' => $line->id, 'type' => $type->value, 'technician_id' => $technicianId, 'product_id' => $product?->id], fn ($v) => $v !== null), $actor);

            return $line;
        });
    }

    /** @param  array{description: string, quantity: string, technician_id?: int|null}  $data */
    public function update(ServiceOrderItem $line, array $data, Employee $actor): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($line, $data, $actor): void {
            $locked = $this->lockOpen($line->order);
            $item = ServiceOrderItem::query()->where('service_order_id', $locked->id)->lockForUpdate()->findOrFail($line->id);

            if ($item->status !== LineStatus::Draft) {
                throw new BusinessRuleViolation('Onaylanmış satır değiştirilemez; gerekirse iptal edip yeni satır ekleyin.');
            }

            $this->assertOwnLine($item, $actor);

            $item->description = mb_substr(trim($data['description']), 0, 255);
            $item->quantity = $item->product_id !== null
                ? Quantity::positive($data['quantity'], $item->product?->unit, 'quantity')
                : $data['quantity'];

            if (ServicePermissions::manages($actor) && array_key_exists('technician_id', $data)) {
                $item->technician_id = $data['technician_id'];
            }

            $item->updated_by = $actor->id;
            $changed = array_keys($item->getDirty());
            $item->save();

            $this->activity->log('service.line_updated', $locked, null, ['line_id' => $item->id, 'fields' => $changed], $actor);
        });
    }

    /** Teknisyen atamasını değiştirir; onaylı satırda da yapılabilir (yalnız danışman). */
    public function assign(ServiceOrderItem $line, ?int $technicianId, Employee $actor): void
    {
        if (! ServicePermissions::manages($actor)) {
            throw new BusinessRuleViolation('Teknisyen atamak için yetkiniz yok.');
        }

        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($line, $technicianId, $actor): void {
            $locked = $this->lockOpen($line->order);
            $item = ServiceOrderItem::query()->where('service_order_id', $locked->id)->lockForUpdate()->findOrFail($line->id);

            if ($item->status === LineStatus::Cancelled) {
                throw new BusinessRuleViolation('İptal edilmiş satıra teknisyen atanamaz.');
            }

            $old = $item->technician_id;
            $item->forceFill(['technician_id' => $technicianId, 'updated_by' => $actor->id])->save();
            $this->activity->log('service.line_assigned', $locked, ['line_id' => $item->id, 'technician_id' => $old], ['line_id' => $item->id, 'technician_id' => $technicianId], $actor);
        });
    }

    /** Taslak satırı siler. Onaylı satır silinmez (iptal edilir). */
    public function delete(ServiceOrderItem $line, Employee $actor): void
    {
        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($line, $actor): void {
            $locked = $this->lockOpen($line->order);
            $item = ServiceOrderItem::query()->where('service_order_id', $locked->id)->lockForUpdate()->findOrFail($line->id);

            if ($item->status !== LineStatus::Draft) {
                throw new BusinessRuleViolation('Onaylanmış satır silinemez; iptal edin.');
            }

            $this->assertOwnLine($item, $actor);

            $item->delete();
            $this->activity->log('service.line_deleted', $locked, ['line_id' => $item->id, 'description' => $item->description], null, $actor);
        });
    }

    /** Onaylı satırı iptal eder (yalnız danışman). Stoktan düşmüş parça çıkış maliyetiyle depoya iade edilir. */
    public function cancel(ServiceOrderItem $line, Employee $actor): void
    {
        if (! ServicePermissions::manages($actor)) {
            throw new BusinessRuleViolation('Satır iptali için yetkiniz yok.');
        }

        DB::connection(TenantContext::CONNECTION)->transaction(function () use ($line, $actor): void {
            $locked = $this->lockOpen($line->order);
            $item = ServiceOrderItem::query()->where('service_order_id', $locked->id)->lockForUpdate()->findOrFail($line->id);

            if ($item->status !== LineStatus::Approved) {
                throw new BusinessRuleViolation('Yalnız onaylı satır iptal edilir; taslak satırı silebilirsiniz.');
            }

            $returned = $item->product_id !== null ? $this->stock->returnLines([(int) $item->id], $actor, 'Satır iptali '.$locked->tracking_no) : 0;

            $item->forceFill(['status' => LineStatus::Cancelled, 'updated_by' => $actor->id])->save();
            $this->activity->log('service.line_cancelled', $locked, null, array_filter(['line_id' => $item->id, 'stock_returned' => $returned > 0 ? true : null], fn ($v) => $v !== null), $actor);
        });
    }

    /** Yalnız atanan servislerde çalışan teknisyen yalnız kendi satırını değiştirebilir. */
    private function assertOwnLine(ServiceOrderItem $item, Employee $actor): void
    {
        if (! ServicePermissions::manages($actor) && $item->technician_id !== $actor->id) {
            throw new BusinessRuleViolation('Yalnız size atanmış satırı değiştirebilirsiniz.');
        }
    }

    private function lockOpen(ServiceOrder $order): ServiceOrder
    {
        $locked = $this->machine->lock($order);

        if ($locked->status->isClosed()) {
            throw new BusinessRuleViolation('Teslim edilmiş veya iptal edilmiş serviste satır değiştirilemez.');
        }

        return $locked;
    }
}
