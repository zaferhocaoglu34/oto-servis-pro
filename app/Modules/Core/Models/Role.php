<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use LogicException;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Support\Config;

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

    /**
     * Rolün sahipleri işletme personelidir. Paket, guard'ın sağlayıcısındaki modeli (master User) kullanır;
     * bu da rol silinirken master veritabanında olmayan pivot tabloya yazmaya çalışır.
     *
     * @return MorphToMany<Employee, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->morphedByMany(
            Employee::class,
            'model',
            Config::modelHasRolesTable(),
            app(PermissionRegistrar::class)->pivotRole,
            Config::morphKey(),
        );
    }

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }
}
