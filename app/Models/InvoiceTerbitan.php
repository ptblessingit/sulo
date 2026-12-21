<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Invoice terbitan PT SULO untuk satu Jemaat/C.K./T.K. (satu edisi atau gabungan).
 * Jenis TAGIHAN adalah invoice biasa (termasuk susulan). Jenis KREDIT adalah nota kredit yang
 * mengurangi invoice asalnya ketika pesanan dikurangi setelah ditagih.
 */
class InvoiceTerbitan extends Model
{
    use HasUuids;

    public const TERBIT = 'TERBIT';

    public const BATAL = 'BATAL';

    public const TAGIHAN = 'TAGIHAN';

    public const KREDIT = 'KREDIT';

    protected $table = 'invoice_terbitan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jatuh_tempo' => 'date', 'dibatalkan_pada' => 'datetime', 'metadata' => 'array', 'total' => 'integer', 'dibayar' => 'integer', 'dikreditkan' => 'integer'];
    }

    public function baris(): HasMany
    {
        return $this->hasMany(InvoiceTerbitanBaris::class, 'invoice_terbitan_id');
    }

    public function pembayaran(): HasMany
    {
        return $this->hasMany(PembayaranInvoiceTerbitan::class, 'invoice_terbitan_id')->orderBy('tanggal');
    }

    /** Invoice tagihan (bukan nota kredit) yang masih aktif. */
    public function scopeTagihanAktif(Builder $q): Builder
    {
        return $q->where('status', self::TERBIT)->where('jenis', self::TAGIHAN);
    }

    public function scopeBelumLunas(Builder $q): Builder
    {
        return $q->tagihanAktif()->whereRaw('dibayar + dikreditkan < total');
    }

    public function scopeLunas(Builder $q): Builder
    {
        return $q->tagihanAktif()->whereRaw('dibayar + dikreditkan >= total');
    }

    /**
     * Angka satu tahun: ditagih bersih (setelah nota kredit), dibayar, piutang, dan jumlah invoice.
     *
     * @return array{ditagih: int, dibayar: int, piutang: int, jumlah: int, lunas: int, belum_lunas: int, kredit: int}
     */
    public static function ringkasTahun(int $tahun): array
    {
        $q = self::where('tahun', $tahun)->tagihanAktif();
        $ditagih = (int) (clone $q)->sum('total') - (int) (clone $q)->sum('dikreditkan');
        $dibayar = (int) (clone $q)->sum('dibayar');
        $piutang = (int) (clone $q)->get(['total', 'dikreditkan', 'dibayar', 'jenis'])->sum(fn (self $i) => $i->sisa());

        return ['ditagih' => $ditagih, 'dibayar' => $dibayar, 'piutang' => $piutang, 'jumlah' => (clone $q)->count(),
            'lunas' => self::where('tahun', $tahun)->lunas()->count(), 'belum_lunas' => self::where('tahun', $tahun)->belumLunas()->count(),
            'kredit' => self::where('tahun', $tahun)->where('status', self::TERBIT)->where('jenis', self::KREDIT)->count()];
    }

    public function asal(): BelongsTo
    {
        return $this->belongsTo(self::class, 'invoice_asal_id');
    }

    /** Nota kredit aktif yang mengurangi invoice ini. */
    public function notaKredit(): HasMany
    {
        return $this->hasMany(self::class, 'invoice_asal_id')->where('status', self::TERBIT)->orderBy('nomor');
    }

    public function batal(): bool
    {
        return $this->status === self::BATAL;
    }

    public function kredit(): bool
    {
        return $this->jenis === self::KREDIT;
    }

    public function susulan(): bool
    {
        return (bool) ($this->metadata['susulan'] ?? false);
    }

    /** Yang harus dibayar setelah dikurangi nota kredit. */
    public function tagihanBersih(): int
    {
        return $this->kredit() ? 0 : max(0, $this->total - $this->dikreditkan);
    }

    public function sisa(): int
    {
        return $this->kredit() ? 0 : max(0, $this->tagihanBersih() - $this->dibayar);
    }

    /** Sudah dibayar melebihi tagihan bersih (karena nota kredit setelah pembayaran). */
    public function lebihBayar(): int
    {
        return $this->kredit() ? 0 : max(0, $this->dibayar - $this->tagihanBersih());
    }

    /** Belum bayar, Sebagian, Lunas, Lebih bayar, Dikreditkan penuh, Nota kredit, atau Dibatalkan. */
    public function statusBayar(): string
    {
        return match (true) {
            $this->batal() => 'Dibatalkan',
            $this->kredit() => 'Nota kredit',
            $this->lebihBayar() > 0 => 'Lebih bayar',
            $this->dikreditkan > 0 && $this->tagihanBersih() === 0 => 'Dikreditkan penuh',
            $this->dibayar >= $this->tagihanBersih() => 'Lunas',
            $this->dibayar > 0 => 'Dibayar sebagian',
            default => 'Belum bayar',
        };
    }

    public function judul(): string
    {
        return $this->kredit() ? 'NOTA KREDIT' : 'INVOICE';
    }

    public function gabungan(): bool
    {
        return $this->baris->count() > 1;
    }
}
