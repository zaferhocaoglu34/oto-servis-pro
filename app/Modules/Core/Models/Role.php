<?php

namespace App\Modules\Core\Models;

use LogicException;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * İşletme rolü (işletme veritabanında). Sistem rolleri (is_system) silinemez.
 */
class Role extends SpatieRole
{
    protected $connection = 'tenant';

    /**
     * Sistem rolleri silinemez. Denetim, paketin ilişkileri koparan "deleting" dinleyicisinden
     * önce çalışsın diye olay yerine burada yapılır.
     */
    public function delete(): ?bool
    {
        if ($this->is_system) {
            throw new LogicException("Sistem rolü silinemez: {$this->name}");
        }

        return parent::delete();
    }

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }
}
