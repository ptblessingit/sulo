<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceTerbitanBaris extends Model
{
    use HasUuids;

    protected $table = 'invoice_terbitan_baris';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'harga' => 'integer', 'subtotal' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(InvoiceTerbitan::class, 'invoice_terbitan_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PublicationEditionOrder::class, 'publication_edition_order_id');
    }
}
