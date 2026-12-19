<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu berkas Excel "Daftar Pemesan" SIGET yang diunggah untuk pemulihan pesanan. */
class ImporPesanan extends Model
{
    protected $table = 'impor_pesanan';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['disimpan_pada' => 'datetime'];
    }

    public function baris(): HasMany
    {
        return $this->hasMany(ImporPesananBaris::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
