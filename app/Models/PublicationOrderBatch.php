<?php

namespace App\Models;

use App\Enums\PublicationOrderBatchStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pesanan satu klasis untuk satu edisi. Struktur sama dengan SIGET. */
class PublicationOrderBatch extends Model
{
    use HasUuids;

    protected $fillable = ['publication_edition_id', 'klasis_organization_id', 'status', 'verified_at', 'verified_by', 'locked_at', 'locked_by', 'reopened_at', 'reopened_by', 'reopen_reason', 'metadata'];

    protected $attributes = ['status' => 'DRAFT'];

    protected function casts(): array
    {
        return [
            'status' => PublicationOrderBatchStatus::class,
            'verified_at' => 'datetime',
            'locked_at' => 'datetime',
            'reopened_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(PublicationEdition::class, 'publication_edition_id');
    }

    public function klasis(): BelongsTo
    {
        return $this->belongsTo(Organisasi::class, 'klasis_organization_id', 'uid');
    }
}
