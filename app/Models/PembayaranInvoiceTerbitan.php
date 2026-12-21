<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PembayaranInvoiceTerbitan extends Model
{
    use HasUuids;

    protected $table = 'pembayaran_invoice_terbitan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(InvoiceTerbitan::class, 'invoice_terbitan_id');
    }
}
