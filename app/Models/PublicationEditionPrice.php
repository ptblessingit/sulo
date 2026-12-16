<?php

namespace App\Models;

use App\Enums\PublicationPriceClass;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Harga satu edisi untuk satu kelas harga. Struktur sama dengan SIGET. */
class PublicationEditionPrice extends Model
{
    use HasUuids;

    protected $fillable = ['publication_edition_id', 'price_class', 'unit_price', 'metadata'];

    protected function casts(): array
    {
        return ['price_class' => PublicationPriceClass::class, 'unit_price' => 'integer', 'metadata' => 'array'];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(PublicationEdition::class, 'publication_edition_id');
    }
}
