<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Master veritabanı (oto_servis_master) modellerinin tabanı.
 * Bağlantı açıkça belirtilir; işletme veritabanına asla yazmaz.
 */
abstract class MasterModel extends Model
{
    protected $connection = 'master';
}
