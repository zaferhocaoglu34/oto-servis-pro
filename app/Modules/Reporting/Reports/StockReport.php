<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Core\Support\Decimal;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportCard;
use App\Modules\Reporting\Support\ReportColumn;
use App\Modules\Reporting\Support\ReportFilters;
use App\Modules\Reporting\Support\ReportPeriod;
use App\Modules\Reporting\Support\ReportResult;
use App\Modules\Reporting\Support\ReportTable;
use App\Modules\Reporting\Support\ValueType;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Stok: bugünkü miktar ve değer, dönemde servislerde en çok kullanılan parçalar, hareketsiz ürünler. Değer maliyet izni ister. */
class StockReport implements Report
{
    private const TOP_PARTS = 50;

    private const IDLE_DAYS = 90;

    public function key(): string
    {
        return 'stok';
    }

    public function title(): string
    {
        return 'Stok';
    }

    public function description(): string
    {
        return 'Depo bazında miktar ve değer, servislerde en çok kullanılan parçalar, 90 gündür servise çıkmamış ürünler.';
    }

    public function permissions(): array
    {
        return ['rapor.stok'];
    }

    public function usesPeriod(): bool
    {
        return true;
    }

    public function usesBranch(): bool
    {
        return true;
    }

    public function build(ReportFilters $filters): ReportResult
    {
        $stocks = $this->stocks($filters)->join('products as p', 'p.id', '=', 's.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->orderBy('w.name')->orderBy('w.id')->orderBy('p.name')->orderBy('p.id')
            ->selectRaw('p.uuid, p.sku, p.name, u.name AS unit, w.id AS warehouse_id, w.name AS warehouse, s.quantity, p.average_cost, ROUND(s.quantity * p.average_cost, 2) AS value')->get();
        [$rows, $warehouses, $total] = [[], [], '0.00'];

        foreach ($stocks as $r) {
            $rows[] = ['url' => route('panel.stock.products.show', ['product' => $r->uuid]), 'sku' => (string) $r->sku, 'name' => (string) $r->name, 'warehouse' => (string) $r->warehouse, 'quantity' => (string) $r->quantity, 'unit' => $r->unit, 'cost' => (string) $r->average_cost, 'value' => (string) $r->value];
            $warehouses[$r->warehouse_id] ??= ['name' => (string) $r->warehouse, 'products' => 0, 'value' => '0.00'];
            $warehouses[$r->warehouse_id]['products']++;
            $warehouses[$r->warehouse_id]['value'] = Decimal::add($warehouses[$r->warehouse_id]['value'], (string) $r->value, 2);
            $total = Decimal::add($total, (string) $r->value, 2);
        }

        $warehouses = array_map(fn (array $w): array => ['products' => (string) $w['products']] + $w, array_values($warehouses));
        $idle = $this->idle($filters);
        $kinds = (string) $stocks->unique('uuid')->count();
        $cards = [new ReportCard('Stokta olan ürün', $kinds, ValueType::Count), new ReportCard(self::IDLE_DAYS.' gündür servise çıkmamış ürün', (string) count($idle), ValueType::Count)];

        if ($filters->seesCost) {
            $idleValue = array_reduce($idle, fn (string $s, array $r): string => Decimal::add($s, (string) $r['value'], 2), '0.00');
            array_unshift($cards, new ReportCard('Stok değeri', $total, ValueType::Money, 'Ortalama maliyetle, KDV hariç'));
            $cards[] = new ReportCard('Hareketsiz stok değeri', $idleValue);
        }

        $sku = [new ReportColumn('sku', 'Stok kodu'), new ReportColumn('name', 'Ürün')];
        $quantity = [new ReportColumn('quantity', 'Miktar', ValueType::Quantity), new ReportColumn('unit', 'Birim')];
        $value = new ReportColumn('value', 'Değer', ValueType::Money);
        $today = 'Bugünkü durum; seçilen dönemden bağımsızdır.';

        return new ReportResult($cards, [
            $this->table($filters, 'Depolara göre', [new ReportColumn('name', 'Depo'), new ReportColumn('products', 'Ürün çeşidi', ValueType::Count), $value], $warehouses, ['name' => 'Toplam', 'products' => $kinds, 'value' => $total],
                $today.' Birden çok depoda olan ürün toplamda bir kez sayılır.', null),
            $this->table($filters, 'Servislerde en çok kullanılan parçalar', [...$sku, ...$quantity, new ReportColumn('services', 'Servis', ValueType::Count), new ReportColumn('value', 'Maliyet', ValueType::Money)],
                $this->used($filters), null, 'Seçilen dönemde servise çıkan, iadeler düşülmüş miktar; ilk '.self::TOP_PARTS.' ürün.'),
            $this->table($filters, self::IDLE_DAYS.' gündür servise çıkmamış ürünler', [...$sku, ...$quantity, new ReportColumn('last', 'Son servis çıkışı', ValueType::Date), $value],
                $idle, null, $today.' Kartı '.self::IDLE_DAYS.' günden yeni olan ürünler sayılmaz.'),
            $this->table($filters, 'Stok listesi', [...$sku, new ReportColumn('warehouse', 'Depo'), ...$quantity, new ReportColumn('cost', 'Ortalama maliyet', ValueType::Cost), $value],
                $rows, ['sku' => 'Toplam', 'value' => $total], $today),
        ]);
    }

    /**
     * Maliyet izni yoksa maliyet sütunları ve değerleri tablodan tamamen çıkarılır.
     *
     * @param  list<ReportColumn>  $columns
     * @param  list<array<string, string|null>>  $rows
     * @param  array<string, string>|null  $total
     */
    private function table(ReportFilters $filters, string $title, array $columns, array $rows, ?array $total, string $note, ?string $link = 'stok.goruntule'): ReportTable
    {
        if (! $filters->seesCost) {
            $hidden = ['value' => 1, 'cost' => 1];
            $columns = array_values(array_filter($columns, fn (ReportColumn $c): bool => ! isset($hidden[$c->key])));
            $rows = array_map(fn (array $r): array => array_diff_key($r, $hidden), $rows);
            $total = $total === null ? null : array_diff_key($total, $hidden);
            $total = $total === null || count($total) < 2 ? null : $total;
        }

        return new ReportTable($title, $columns, $rows, $total, $note, linkPermission: $link);
    }

    /** Miktarı sıfır olmayan depo bakiyeleri. */
    private function stocks(ReportFilters $filters): Builder
    {
        return $filters->branches(DB::connection(TenantContext::CONNECTION)->table('product_stocks as s')->join('warehouses as w', 'w.id', '=', 's.warehouse_id'), 'w.branch_id')
            ->where('s.quantity', '!=', 0);
    }

    /** @return list<array<string, string|null>> */
    private function used(ReportFilters $filters): array
    {
        $db = DB::connection(TenantContext::CONNECTION);
        $used = $filters->branches($db->table('stock_movements as m')->join('warehouses as w', 'w.id', '=', 'm.warehouse_id'), 'w.branch_id')
            ->join('service_order_items as i', 'i.id', '=', 'm.source_id')
            ->whereIn('m.movement_type', [MovementType::ServiceIssue->value, MovementType::ServiceReturn->value])
            ->where('m.created_at', '>=', $filters->period->start())->where('m.created_at', '<', $filters->period->end())
            ->groupBy('m.product_id')->havingRaw('SUM(m.quantity) < 0')
            ->selectRaw('m.product_id, -SUM(m.quantity) AS quantity, -SUM(m.total_cost) AS value,
                COUNT(DISTINCT CASE WHEN m.movement_type = ? AND NOT EXISTS (SELECT 1 FROM stock_movements r WHERE r.reversal_of_id = m.id) THEN i.service_order_id END) AS services', [MovementType::ServiceIssue->value]);

        return $db->query()->fromSub($used, 'x')->join('products as p', 'p.id', '=', 'x.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->orderByDesc('x.quantity')->orderBy('p.sku')->limit(self::TOP_PARTS)
            ->select(['p.uuid', 'p.sku', 'p.name', 'u.name as unit', 'x.quantity', 'x.value', 'x.services'])->get()
            ->map(fn (object $r): array => ['url' => route('panel.stock.products.show', ['product' => $r->uuid]), 'sku' => (string) $r->sku, 'name' => (string) $r->name, 'quantity' => (string) $r->quantity, 'unit' => $r->unit, 'services' => (string) $r->services, 'value' => (string) $r->value])->all();
    }

    /** @return list<array<string, string|null>> */
    private function idle(ReportFilters $filters): array
    {
        $db = DB::connection(TenantContext::CONNECTION);
        $limit = ReportPeriod::today()->subDays(self::IDLE_DAYS)->utc()->format('Y-m-d H:i:s');
        $last = $filters->branches($db->table('stock_movements as m')->join('warehouses as w', 'w.id', '=', 'm.warehouse_id'), 'w.branch_id')
            ->leftJoin('stock_movements as r', 'r.reversal_of_id', '=', 'm.id')->whereNull('r.id')
            ->where('m.movement_type', MovementType::ServiceIssue->value)->groupBy('m.product_id')->selectRaw('m.product_id, MAX(m.created_at) AS last_at');
        $stock = $this->stocks($filters)->groupBy('s.product_id')->havingRaw('SUM(s.quantity) > 0')->selectRaw('s.product_id, SUM(s.quantity) AS quantity');

        return $db->query()->fromSub($stock, 't')->join('products as p', 'p.id', '=', 't.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->leftJoinSub($last, 'l', 'l.product_id', '=', 't.product_id')
            ->where('p.created_at', '<', $limit)->where(fn (Builder $q) => $q->whereNull('l.last_at')->orWhere('l.last_at', '<', $limit))
            // Sıra da maliyeti ele vermesin: izin yoksa stok koduna göre.
            ->when($filters->seesCost, fn (Builder $q) => $q->orderByDesc('value'))->orderBy('p.sku')
            ->selectRaw('p.uuid, p.sku, p.name, u.name AS unit, t.quantity, ROUND(t.quantity * p.average_cost, 2) AS value, '.ReportPeriod::daySql('l.last_at').' AS last_day')->get()
            ->map(fn (object $r): array => ['url' => route('panel.stock.products.show', ['product' => $r->uuid]), 'sku' => (string) $r->sku, 'name' => (string) $r->name, 'quantity' => (string) $r->quantity, 'unit' => $r->unit, 'last' => $r->last_day, 'value' => (string) $r->value])->all();
    }
}
