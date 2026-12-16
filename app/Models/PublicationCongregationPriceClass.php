<?php

namespace App\Models;

use App\Enums\PublicationPriceClass;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kelas harga (Kota/Desa) satu Jemaat, C.K., atau T.K.
 * `organization_id` adalah UUID organisasi SIGET (= organisasi.siget_id).
 */
class PublicationCongregationPriceClass extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'price_class', 'metadata'];

    protected function casts(): array
    {
        return ['price_class' => PublicationPriceClass::class, 'metadata' => 'array'];
    }

    public function organisasi(): BelongsTo
    {
        return $this->belongsTo(Organisasi::class, 'organization_id', 'siget_id');
    }
}
