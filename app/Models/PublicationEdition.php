<?php

namespace App\Models;

use App\Enums\PublicationEditionStatus;
use App\Enums\PublicationPriceClass;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Edisi terbitan per tahun dan urutan. Struktur sama dengan SIGET. */
class PublicationEdition extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = ['publication_id', 'year', 'sequence', 'code', 'name', 'period_start', 'period_end', 'planned_shipping_date', 'actual_shipping_date', 'status', 'unit_price', 'metadata'];

    protected $attributes = ['status' => 'DRAFT'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'sequence' => 'integer',
            'period_start' => 'date',
            'period_end' => 'date',
            'planned_shipping_date' => 'date',
            'actual_shipping_date' => 'date',
            'status' => PublicationEditionStatus::class,
            'unit_price' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PublicationEditionOrder::class, 'publication_edition_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PublicationEditionPrice::class, 'publication_edition_id');
    }

    public function harga(PublicationPriceClass $kelas): ?int
    {
        $harga = $this->relationLoaded('prices')
            ? $this->prices->first(fn (PublicationEditionPrice $p) => $p->price_class === $kelas)
            : $this->prices()->where('price_class', $kelas->value)->first();

        return $harga?->unit_price;
    }

    /** Harga Kelas Kota dan Kelas Desa sudah ditetapkan. */
    public function hargaLengkap(): bool
    {
        return collect(PublicationPriceClass::cases())->every(fn ($k) => $this->harga($k) !== null);
    }
}
