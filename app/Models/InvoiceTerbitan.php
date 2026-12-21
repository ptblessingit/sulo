<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Invoice terbitan PT SULO untuk satu Jemaat/C.K./T.K. (satu edisi atau gabungan). */
class InvoiceTerbitan extends Model
{
    use HasUuids;

    public const TERBIT = 'TERBIT';

    public const BATAL = 'BATAL';

    protected $table = 'invoice_terbitan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jatuh_tempo' => 'date', 'dibatalkan_pada' => 'datetime', 'metadata' => 'array', 'total' => 'integer', 'dibayar' => 'integer'];
    }

    public function baris(): HasMany
    {
        return $this->hasMany(InvoiceTerbitanBaris::class, 'invoice_terbitan_id');
    }

    public function pembayaran(): HasMany
    {
        return $this->hasMany(PembayaranInvoiceTerbitan::class, 'invoice_terbitan_id')->orderBy('tanggal');
    }

    public function batal(): bool
    {
        return $this->status === self::BATAL;
    }

    public function sisa(): int
    {
        return max(0, $this->total - $this->dibayar);
    }

    /** Belum bayar, Sebagian, Lunas, atau Dibatalkan. */
    public function statusBayar(): string
    {
        return match (true) {
            $this->batal() => 'Dibatalkan',
            $this->dibayar >= $this->total => 'Lunas',
            $this->dibayar > 0 => 'Dibayar sebagian',
            default => 'Belum bayar',
        };
    }

    public function gabungan(): bool
    {
        return $this->baris->count() > 1;
    }
}
