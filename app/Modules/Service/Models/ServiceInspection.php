<?php

namespace App\Modules\Service\Models;

use App\Modules\Core\Models\Document;
use App\Modules\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Araç kabul kontrol listesi: hasar işaretleri, yakıt seviyesi (0–8), araçta bırakılan eşyalar, imza. */
class ServiceInspection extends TenantModel
{
    protected $table = 'service_inspections';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fuel_level' => 'integer',
            'damage_marks' => 'array',
            'checklist' => 'array',
            'signed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Document, $this> */
    public function signature(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'signature_document_id');
    }
}
