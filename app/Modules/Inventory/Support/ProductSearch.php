<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ürün arama: stok kodu ve OEM no başlangıca, barkod tam eşleşmeye, ad içeriğe göre.
 * Barkod okuyucu klavye gibi yazıp Enter'a basar; tam barkod eşleşmesi önce gelir.
 */
final class ProductSearch
{
    /** @return Builder<Product> */
    public static function query(?string $term): Builder
    {
        $query = Product::query();
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $upper = mb_strtoupper($term, 'UTF-8');
        $like = addcslashes($upper, '\\%_');

        return $query->where(function (Builder $q) use ($term, $like): void {
            $q->where('sku', 'like', $like.'%')
                ->orWhere('barcode', $term)
                ->orWhere('oem_no', 'like', $like.'%')
                ->orWhere('name', 'like', '%'.addcslashes($term, '\\%_').'%');
        })->orderByRaw('CASE WHEN barcode = ? OR sku = ? THEN 0 ELSE 1 END', [$term, $upper]);
    }

    /**
     * Kritik seviyenin altındaki (veya eşit) etkin, takipli ürünler; toplam miktar tüm depolardır.
     *
     * @return Builder<Product>
     */
    public static function critical(): Builder
    {
        return Product::query()
            ->where('is_active', true)
            ->where('is_stock_tracked', true)
            ->whereNotNull('critical_level')
            ->withSum('stocks as total_quantity', 'quantity')
            ->whereRaw('COALESCE((SELECT SUM(ps.quantity) FROM product_stocks ps WHERE ps.product_id = products.id), 0) <= products.critical_level');
    }

    /**
     * Formdaki ürün alanını çözer: "STOKKODU · Ürün adı" (öneri listesinden), yalnız stok kodu veya barkod.
     * Barkod okuyucunun yazdığı değer de böyle çözülür.
     */
    public static function resolveCode(?string $value): ?int
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $code = trim(explode(' · ', $value, 2)[0]);
        $id = Product::query()->where('sku', mb_strtoupper($code, 'UTF-8'))->value('id')
            ?? Product::query()->where('barcode', $code)->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Eksi bakiyeli depo satırı olan ürün sayısı (eksi stok izni açıkken işaretlenir). */
    public static function negativeCount(): int
    {
        return (int) Product::query()->whereHas('stocks', fn ($q) => $q->where('quantity', '<', 0))->count();
    }
}
