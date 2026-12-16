<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Salinan organisasi dari SIGET. Hanya diubah oleh sinkronisasi, bukan lewat formulir. */
class Organisasi extends Model
{
    protected $table = 'organisasi';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['aktif' => 'boolean', 'disinkron_pada' => 'datetime'];
    }

    public function induk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'induk_id');
    }

    public function anak(): HasMany
    {
        return $this->hasMany(self::class, 'induk_id');
    }
}
