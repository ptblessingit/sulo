<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Salinan alamat organisasi dari SIGET. Hanya diubah oleh sinkronisasi. */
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
