<?php

namespace App\Models;

use App\Enums\PublicationPriceClass;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kelas harga (Kota/Desa) satu Jemaat, C.K., atau T.K.
 * `organization_id` adalah UUID organisasi SIGET (= organisasi.uid).
 */
class PublicationCongregationPriceClass extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'price_class', 'metadata', 'locked_at', 'locked_by', 'lock_source'];

    public const KUNCI_MANUAL = 'MANUAL';

    public const KUNCI_BATCH = 'BATCH';

    protected function casts(): array
    {
        return ['price_class' => PublicationPriceClass::class, 'metadata' => 'array', 'locked_at' => 'datetime'];
    }

    public function organisasi(): BelongsTo
    {
        return $this->belongsTo(Organisasi::class, 'organization_id', 'uid');
    }

    public function terkunci(): bool
    {
        return $this->locked_at !== null;
    }

    public function pengunci(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    /** Untuk tooltip: "Dikunci Matelda, 21 Des 2026 (batch klasis)". */
    public function keteranganKunci(): ?string
    {
        if (! $this->locked_at) {
            return null;
        }

        return 'Dikunci'.($this->pengunci?->name ? ' oleh '.$this->pengunci->name : '').', '.$this->locked_at->translatedFormat('j M Y')
            .($this->lock_source === self::KUNCI_BATCH ? ' (harga sudah dibekukan di batch klasis)' : '');
    }
}
