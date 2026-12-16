<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catatan setiap kali data organisasi disinkronkan dari SIGET. */
class SinkronOrganisasi extends Model
{
    protected $table = 'sinkron_organisasi';

    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
