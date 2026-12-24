<?php

namespace App\Modules\Inventory\Enums;

/** Stok hareket türleri (Aşama 7 planı, "Stok hareketleri" tablosu). Giriş artı, çıkış eksi miktar yazar. */
enum MovementType: string
{
    case Opening = 'opening';
    case Purchase = 'purchase';
    case PurchaseReversal = 'purchase_reversal';
    case ServiceIssue = 'service_issue';
    case ServiceReturn = 'service_return';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case CountAdjustment = 'count_adjustment';
    case ManualAdjustment = 'manual_adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Opening => 'Açılış stoku',
            self::Purchase => 'Alış girişi',
            self::PurchaseReversal => 'Alış iptali',
            self::ServiceIssue => 'Servis çıkışı',
            self::ServiceReturn => 'Servis iadesi',
            self::TransferOut => 'Transfer çıkışı',
            self::TransferIn => 'Transfer girişi',
            self::CountAdjustment => 'Sayım farkı',
            self::ManualAdjustment => 'Elle düzeltme',
        };
    }

    /** Ortalama maliyeti yeniden hesaplatan girişler; diğerleri ortalamayı değiştirmez. */
    public function recalculatesAverage(): bool
    {
        return in_array($this, [self::Opening, self::Purchase, self::ServiceReturn], true);
    }
}
