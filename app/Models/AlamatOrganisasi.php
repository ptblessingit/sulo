<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alamat organisasi. Sumber: sinkronisasi API SIGET (`sumber` dari API), atau pemulihan dari
 * database SIGET lama (`sumber` = SIGET_LAMA, perintah sulo:pulihkan-siget-lama).
 * Perhatian: sinkron `--dari=siget` menghapus alamat yang tidak ada di daftar API.
 */
class AlamatOrganisasi extends Model
{
    protected $table = 'alamat_organisasi';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['diperbarui_siget_pada' => 'datetime', 'disinkron_pada' => 'datetime'];
    }

    public function organisasi(): BelongsTo
    {
        return $this->belongsTo(Organisasi::class);
    }

    /** Alamat dalam satu baris untuk tampilan dan label. */
    public function getLengkapAttribute(): string
    {
        return collect([$this->alamat, $this->desa, $this->kecamatan, $this->kabupaten, $this->provinsi, $this->kode_pos])
            ->filter(fn ($v) => filled($v))->implode(', ');
    }
}
