<?php

namespace App\Enums;

/** Status pencocokan satu baris impor pesanan dari Excel. */
enum ImporPesananStatus: string
{
    case Menunggu = 'MENUNGGU';      // data organisasi belum ada / belum dicocokkan
    case Cocok = 'COCOK';            // satu jemaat cocok di klasis yang sama
    case Manual = 'MANUAL';          // dipilih petugas
    case Ragu = 'RAGU';              // lebih dari satu kandidat, atau cocok di klasis lain
    case TidakCocok = 'TIDAK_COCOK';
    case Dilewati = 'DILEWATI';      // jumlah 0 atau ditandai petugas
    case Tersimpan = 'TERSIMPAN';    // sudah menjadi pesanan

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu data organisasi',
            self::Cocok => 'Cocok',
            self::Manual => 'Dipilih manual',
            self::Ragu => 'Perlu ditinjau',
            self::TidakCocok => 'Tidak ditemukan',
            self::Dilewati => 'Dilewati',
            self::Tersimpan => 'Tersimpan',
        };
    }

    public function warna(): string
    {
        return match ($this) {
            self::Cocok, self::Manual => 'success',
            self::Tersimpan => 'primary',
            self::Ragu => 'warning',
            self::TidakCocok => 'danger',
            self::Menunggu, self::Dilewati => 'gray',
        };
    }

    public function siapDisimpan(): bool
    {
        return in_array($this, [self::Cocok, self::Manual], true);
    }

    /** @return array<string, string> */
    public static function pilihan(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
