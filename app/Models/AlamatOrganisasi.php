<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alamat organisasi. Sumber: sinkronisasi API SIGET (`sumber` dari API), atau pemulihan dari
 * database SIGET lama (`sumber` = SIGET_LAMA, perintah sulo:pulihkan-siget-lama).
 * Perhatian: sinkron `--dari=siget` menghapus alamat yang tidak ada di daftar API.
 * `kelengkapan` dihitung otomatis setiap disimpan; `lewat_induk` = paket C.K./T.K. dititip ke Jemaat induk.
 */
class AlamatOrganisasi extends Model
{
    protected $table = 'alamat_organisasi';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['diperbarui_siget_pada' => 'datetime', 'disinkron_pada' => 'datetime', 'lewat_induk' => 'boolean'];
    }

    public const LENGKAP = 'LENGKAP';

    /** Isinya hanya nama gereja/penerima, tanpa desa, jalan, atau patokan. */
    public const NAMA = 'NAMA';

    public const KOSONG = 'KOSONG';

    protected static function booted(): void
    {
        static::saving(function (self $a) {
            $a->kelengkapan = self::hitungKelengkapan(
                collect([$a->alamat, $a->desa, $a->kecamatan, $a->kabupaten])->filter(fn ($v) => filled($v))->implode(', '),
                [$a->organisasi?->nama, $a->nama_penerima],
            );
        });
    }

    /**
     * LENGKAP bila alamat berisi sesuatu selain nama gereja (mis. "Gereja Toraja CK. Ba'tan" = NAMA).
     *
     * @param  list<?string>  $nama  nama organisasi dan penerima
     */
    public static function hitungKelengkapan(?string $alamat, array $nama = []): string
    {
        $kata = fn (?string $s) => collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $s), -1, PREG_SPLIT_NO_EMPTY));
        $isi = $kata($alamat);
        if ($isi->isEmpty()) {
            return self::KOSONG;
        }
        $abaikan = collect(['gereja', 'toraja', 'jemaat', 'ck', 'tk', 'c', 'k', 't', 'cabang', 'kebaktian', 'tempat', 'klasis', 'gt'])
            ->merge(collect($nama)->flatMap(fn ($n) => $kata($n)));

        return $isi->diff($abaikan)->isEmpty() ? self::NAMA : self::LENGKAP;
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
