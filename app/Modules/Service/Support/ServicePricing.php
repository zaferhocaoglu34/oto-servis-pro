<?php

namespace App\Modules\Service\Support;

use App\Modules\Core\Exceptions\BusinessRuleViolation;
use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use App\Modules\Core\Support\Decimal;
use App\Modules\Core\Support\TenantSettings;
use App\Modules\Inventory\Support\Quantity;
use App\Modules\Panel\Http\Middleware\RequirePermission;
use App\Modules\Service\Enums\LineStatus;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * Servis satırlarının fiyatı, indirimi ve servis toplamı (Aşama 8). Çağıran servis kaydını kilitlemiş olmalıdır.
 *
 * İndirim sınırı: ayar.yonet yetkisi olmayan personelin yaptığı bir değişiklik, servisin toplam indirim oranını
 * hem yükseltiyor hem de ayardaki sınırın üstüne çıkarıyorsa reddedilir. Kart fiyatının altındaki birim fiyat da
 * indirim sayılır; kartı olmayan satırda karşılaştırma yapılmaz.
 */
class ServicePricing
{
    public function __construct(
        private readonly TenantSettings $settings,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * Formdan gelen fiyat alanlarını satıra uygular; verilmeyen alanlar satırdaki değerinde kalır.
     *
     * @param  array<string, mixed>  $data  unit_price, price_includes_vat, vat_rate, discount_type (rate|amount), discount_value
     */
    public function fill(ServiceOrderItem $item, array $data): void
    {
        if (self::given($data, 'unit_price')) {
            $item->unit_price = Quantity::money($data['unit_price'], 'unit_price');
        }

        if (isset($data['price_includes_vat'])) {
            $item->price_includes_vat = (bool) $data['price_includes_vat'];
        }

        if (self::given($data, 'vat_rate')) {
            $item->vat_rate = self::rate($data['vat_rate'], 'vat_rate', 'KDV oranı');
        }

        if (self::given($data, 'discount_value')) {
            $byRate = ($data['discount_type'] ?? 'amount') === 'rate';
            $item->discount_rate = $byRate ? self::rate($data['discount_value'], 'discount_value', 'İndirim oranı') : '0';
            $item->discount_amount = $byRate ? '0' : Quantity::money($data['discount_value'], 'discount_value');
        }

        $this->calculate($item);
    }

    /** Satır tutarlarını güncel miktar, fiyat ve indirimle yeniden hesaplar. */
    public function calculate(ServiceOrderItem $item): void
    {
        $r = LinePricing::calculate((string) $item->quantity, (string) $item->unit_price, $item->price_includes_vat, (string) $item->vat_rate, (string) $item->discount_rate, (string) $item->discount_amount);

        $item->forceFill(['discount_amount' => $r['discount'], 'line_subtotal' => $r['net'], 'line_vat' => $r['vat'], 'line_total' => $r['total']]);
    }

    /**
     * Genel indirimi (oran veya tutar) satırlara dağıtır; satırın indirimi tutar indirimine döner.
     */
    public function applyGeneralDiscount(ServiceOrder $locked, string $type, string $value, Employee $actor): void
    {
        $items = $this->activeItems($locked)->filter(fn (ServiceOrderItem $i) => Decimal::cmp((string) $i->line_total, '0') > 0);
        $totals = $items->mapWithKeys(fn (ServiceOrderItem $i) => [(int) $i->id => (string) $i->line_total])->all();
        $sum = array_reduce($totals, fn (string $c, string $t) => Decimal::add($c, $t, 2), '0.00');

        $discount = $type === 'rate'
            ? LinePricing::percent($sum, self::rate($value, 'general_discount', 'İndirim oranı'))
            : Quantity::money($value, 'general_discount');

        if (Decimal::isZero($discount)) {
            throw new BusinessRuleViolation('İndirim sıfırdan büyük olmalı.', 'general_discount');
        }

        $shares = LinePricing::distribute($discount, $totals);

        foreach ($items as $item) {
            $item->forceFill([
                'discount_rate' => '0',
                'discount_amount' => Decimal::add((string) $item->discount_amount, $shares[(int) $item->id], 2),
                'updated_by' => $actor->id,
            ]);
            $this->calculate($item);
            $item->save();
        }

        $this->activity->log('service.general_discount', $locked, ['grand_total' => $sum], ['type' => $type, 'value' => $value, 'discount' => $discount, 'grand_total' => Decimal::sub($sum, $discount, 2)], $actor);
    }

    public function clearDiscounts(ServiceOrder $locked, Employee $actor): void
    {
        $old = (string) $locked->discount_total;

        foreach ($this->activeItems($locked) as $item) {
            $item->forceFill(['discount_rate' => '0', 'discount_amount' => '0', 'updated_by' => $actor->id]);
            $this->calculate($item);
            $item->save();
        }

        $this->activity->log('service.discounts_cleared', $locked, ['discount_total' => $old], ['discount_total' => '0.00'], $actor);
    }

    /** Servis toplamlarını iptal edilmemiş satırlardan yeniden yazar. */
    public function refreshTotals(ServiceOrder $locked): void
    {
        $totals = ['subtotal' => '0.00', 'discount_total' => '0.00', 'vat_total' => '0.00', 'grand_total' => '0.00'];

        foreach ($this->activeItems($locked) as $item) {
            $totals['discount_total'] = Decimal::add($totals['discount_total'], (string) $item->discount_amount, 2);
            $totals['vat_total'] = Decimal::add($totals['vat_total'], (string) $item->line_vat, 2);
            $totals['grand_total'] = Decimal::add($totals['grand_total'], (string) $item->line_total, 2);
        }

        // Ara toplam KDV dahil, indirimsiz tutardır: ara toplam − indirim = genel toplam.
        $totals['subtotal'] = Decimal::add($totals['grand_total'], $totals['discount_total'], 2);
        $locked->forceFill($totals)->save();
    }

    /** Taslak satırların KDV dahil toplamı (müşteri onayına sunulan tutar). */
    public function draftTotal(ServiceOrder $order): string
    {
        return $this->activeItems($order)->where('status', LineStatus::Draft)
            ->reduce(fn (string $c, ServiceOrderItem $i) => Decimal::add($c, (string) $i->line_total, 2), '0.00');
    }

    /** @return array{base: string, reduction: string} Kart fiyatına göre tutar ve ondan yapılan toplam indirim. */
    public function reduction(ServiceOrder $order): array
    {
        $base = '0';
        $reduction = '0';

        foreach ($this->activeItems($order)->load(['product', 'laborDefinition']) as $item) {
            $gross = Decimal::add((string) $item->line_total, (string) $item->discount_amount, 2);
            $card = $item->product ?? $item->laborDefinition;

            if ($card !== null) {
                $cardGross = LinePricing::gross((string) $item->quantity, $item->product !== null ? (string) $item->product->sale_price : (string) $item->laborDefinition?->unit_price, (bool) $card->getAttribute('price_includes_vat'), (string) $card->getAttribute('vat_rate'));
                $gross = Decimal::cmp($cardGross, $gross) > 0 ? $cardGross : $gross;
            }

            $base = Decimal::add($base, $gross, 2);
            $reduction = Decimal::add($reduction, Decimal::sub($gross, (string) $item->line_total, 2), 2);
        }

        return ['base' => $base, 'reduction' => $reduction];
    }

    /**
     * @param  array{base: string, reduction: string}  $before
     */
    public function assertDiscountAllowed(ServiceOrder $order, array $before, Employee $actor, string $field, bool $pricing): void
    {
        $after = $this->reduction($order);

        if ($pricing && Decimal::cmp($after['reduction'], $before['reduction']) > 0 && ! RequirePermission::allows($actor, ['servis.indirim'])) {
            throw new BusinessRuleViolation('İndirim yapma veya kart fiyatının altına inme yetkiniz yok.', $field);
        }

        if (RequirePermission::allows($actor, ['ayar.yonet']) || Decimal::isZero($after['reduction'])) {
            return;
        }

        $limit = $this->discountLimit();
        $exceeds = Decimal::cmp(Decimal::mul($after['reduction'], '100', 6), Decimal::mul($after['base'], $limit, 6)) > 0;
        $raised = Decimal::isZero($before['base'])
            || Decimal::cmp(Decimal::mul($after['reduction'], $before['base'], 6), Decimal::mul($before['reduction'], $after['base'], 6)) > 0;

        if ($exceeds && $raised) {
            throw new BusinessRuleViolation('Bu değişiklik servisin indirimini izin verilen %'.Decimal::forDisplay($limit).' sınırının üstüne çıkarıyor. Yöneticinize danışın.', $field);
        }
    }

    public function discountLimit(): string
    {
        return Decimal::round((string) $this->settings->get(TenantSettings::DISCOUNT_LIMIT, TenantSettings::DISCOUNT_LIMIT_DEFAULT), 2);
    }

    /** @return Collection<int, ServiceOrderItem> */
    private function activeItems(ServiceOrder $order): Collection
    {
        return ServiceOrderItem::query()->where('service_order_id', $order->id)->where('status', '!=', LineStatus::Cancelled->value)->orderBy('id')->get();
    }

    private static function rate(mixed $value, string $field, string $label): string
    {
        $rate = Quantity::money($value, $field);

        if (Decimal::cmp($rate, '100') > 0) {
            throw new BusinessRuleViolation("{$label} 100'den büyük olamaz.", $field);
        }

        return $rate;
    }

    /** @param  array<string, mixed>  $data */
    private static function given(array $data, string $key): bool
    {
        return isset($data[$key]) && trim((string) $data[$key]) !== '';
    }
}
