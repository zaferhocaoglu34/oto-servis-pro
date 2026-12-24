<?php

namespace App\Modules\Accounting\Enums;

/** Kasa/banka hareket türü. Tutar girişte artı, çıkışta eksidir. */
enum CashMovementType: string
{
    case Collection = 'collection';
    case Refund = 'refund';
    case SupplierPayment = 'supplier_payment';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case Opening = 'opening';
    case Expense = 'expense';
    case OtherIn = 'other_in';
    case OtherOut = 'other_out';

    public function label(): string
    {
        return match ($this) {
            self::Collection => 'Tahsilat',
            self::Refund => 'Para iadesi',
            self::SupplierPayment => 'Tedarikçi ödemesi',
            self::TransferIn => 'Transfer girişi',
            self::TransferOut => 'Transfer çıkışı',
            self::Opening => 'Açılış bakiyesi',
            self::Expense => 'Gider',
            self::OtherIn => 'Diğer giriş',
            self::OtherOut => 'Diğer çıkış',
        };
    }

    /** @return list<self> Kasa ekranından elle girilebilen türler */
    public static function manual(): array
    {
        return [self::Expense, self::OtherIn, self::OtherOut, self::Opening];
    }

    public function isOutflow(): bool
    {
        return in_array($this, [self::Refund, self::SupplierPayment, self::TransferOut, self::Expense, self::OtherOut], true);
    }

    /** Tahsilat, iade ve ödeme hareketleri kendi kaydının iptaliyle geri alınır. */
    public function isReversibleHere(): bool
    {
        return ! in_array($this, [self::Collection, self::Refund, self::SupplierPayment], true);
    }
}
