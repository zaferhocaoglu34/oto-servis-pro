<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Enums\DocumentCategory;
use App\Modules\Platform\Models\Concerns\HasPublicUuid;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * İşletme belgesi (fotoğraf, imza, fatura). Dosya işletmenin kendi klasöründe ("tenant" diski) durur.
 */
class Document extends TenantModel
{
    use HasPublicUuid;
    use SoftDeletes;

    protected $table = 'documents';

    protected $fillable = [
        'documentable_type',
        'documentable_id',
        'category',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size_bytes',
        'checksum_sha256',
        'uploaded_by',
    ];

    protected $hidden = [
        'disk',
        'path',
    ];

    protected function casts(): array
    {
        return [
            'category' => DocumentCategory::class,
            'size_bytes' => 'integer',
        ];
    }

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }
}
