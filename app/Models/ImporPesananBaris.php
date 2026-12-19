<?php

namespace App\Models;

use App\Enums\ImporPesananStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImporPesananBaris extends Model
{
    protected $table = 'impor_pesanan_baris';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => ImporPesananStatus::class, 'jumlah' => 'integer'];
    }

    public function impor(): BelongsTo
    {
        return $this->belongsTo(ImporPesanan::class, 'impor_pesanan_id');
    }

    public function organisasi(): BelongsTo
    {
        return $this->belongsTo(Organisasi::class, 'organization_id', 'uid');
    }

    public function edisi(): BelongsTo
    {
        return $this->belongsTo(PublicationEdition::class, 'kode_edisi', 'code');
    }
}
