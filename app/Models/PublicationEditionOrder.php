<?php

namespace App\Models;

use App\Enums\PublicationOrderChangeType;
use App\Enums\PublicationPriceClass;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pesanan satu Jemaat / C.K. / T.K. untuk satu edisi. Struktur sama dengan SIGET.
 * Kontak pemesan (data pribadi) ada di metadata['public_order'] seperti di SIGET.
 */
class PublicationEditionOrder extends Model
{
    use HasUuids;

    protected $fillable = ['publication_edition_id', 'organization_id', 'quantity', 'previous_quantity', 'change_type', 'price_class_snapshot', 'unit_price_snapshot', 'subtotal', 'verified_at', 'verified_by', 'metadata'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'previous_quantity' => 'integer',
            'change_type' => PublicationOrderChangeType::class,
            'price_class_snapshot' => PublicationPriceClass::class,
            'unit_price_snapshot' => 'integer',
            'subtotal' => 'integer',
            'verified_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(PublicationEdition::class, 'publication_edition_id');
    }

    public function organisasi(): BelongsTo
    {
        return $this->belongsTo(Organisasi::class, 'organization_id', 'uid');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(PublicationOrderChange::class);
    }

    public function telepon(): ?string
    {
        return $this->metadata['public_order']['contact_phone'] ?? null;
    }
}
