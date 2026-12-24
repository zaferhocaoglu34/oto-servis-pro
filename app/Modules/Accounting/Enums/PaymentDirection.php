<?php

namespace App\Modules\Accounting\Enums;

/** Paranın yönü: in = işletmeye giren (tahsilat), out = işletmeden çıkan (iade, tedarikçi ödemesi). */
enum PaymentDirection: string
{
    case In = 'in';
    case Out = 'out';
}
