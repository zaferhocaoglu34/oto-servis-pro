<?php

namespace App\Modules\Accounting\Enums;

/** Cari hareket türü. Ters kayıt aynı türle yazılır ve reversal_of_id ile aslına bağlanır. */
enum TransactionType: string
{
    case Service = 'service';
    case Collection = 'collection';
    case Refund = 'refund';
    case Purchase = 'purchase';
    case SupplierPayment = 'supplier_payment';
    case Opening = 'opening';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Service => 'Servis',
            self::Collection => 'Tahsilat',
            self::Refund => 'Para iadesi',
            self::Purchase => 'Alış faturası',
            self::SupplierPayment => 'Tedarikçi ödemesi',
            self::Opening => 'Açılış bakiyesi',
            self::Manual => 'Elle kayıt',
        };
    }

    /** Cari ekranından ters kayıtla geri alınabilir; diğerleri kendi belgesinin iptaliyle geri alınır. */
    public function isManual(): bool
    {
        return $this === self::Opening || $this === self::Manual;
    }
}
