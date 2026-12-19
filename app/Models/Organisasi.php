<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Salinan organisasi dari SIGET. Hanya diubah oleh sinkronisasi, bukan lewat formulir. */
class Organisasi extends Model
{
    /** Kode jenis dari SIGET (organization_types.code, disimpan huruf kecil). */
    public const JENIS_WILAYAH = 'region';

    public const JENIS_KLASIS = 'classis';

    public const JENIS_JEMAAT = 'congregation';

    /** Jenis yang boleh memesan terbitan dan punya kelas harga: Jemaat, C.K., T.K. */
    public const JENIS_PEMESAN = ['congregation', 'branch_congregation', 'worship_place'];

    /** C.K. dan T.K. berada di bawah Jemaat. */
    public const JENIS_CABANG = ['branch_congregation', 'worship_place'];

    protected $table = 'organisasi';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['aktif' => 'boolean', 'urutan' => 'integer', 'disinkron_pada' => 'datetime', 'simpeg_disinkron_pada' => 'datetime'];
    }

    public function induk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'induk_id');
    }

    public function alamat(): HasOne
    {
        return $this->hasOne(AlamatOrganisasi::class);
    }

    public function kelasHarga(): HasOne
    {
        return $this->hasOne(PublicationCongregationPriceClass::class, 'organization_id', 'uid');
    }

    /** Klasis untuk Jemaat (induk) atau C.K./T.K. (induk dari induk). */
    public function klasis(): ?self
    {
        return in_array($this->jenis, self::JENIS_CABANG, true) ? $this->induk?->induk : $this->induk;
    }

    public function wilayah(): ?self
    {
        return $this->klasis()?->induk;
    }

    public function anak(): HasMany
    {
        return $this->hasMany(self::class, 'induk_id');
    }
}
