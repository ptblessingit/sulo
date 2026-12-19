<?php

namespace App\Models;

use App\Enums\PublicationOrderChangeType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat perubahan jumlah pesanan. Struktur sama dengan SIGET. */
class PublicationOrderChange extends Model
{
    use HasUuids;

    protected $fillable = ['publication_edition_order_id', 'publication_edition_id', 'organization_id', 'old_quantity', 'new_quantity', 'quantity_delta', 'change_type', 'changed_by', 'source', 'reason', 'metadata'];

    protected function casts(): array
    {
        return ['change_type' => PublicationOrderChangeType::class, 'metadata' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PublicationEditionOrder::class, 'publication_edition_order_id');
    }
}
