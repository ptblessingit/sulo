<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Domain\Publication\Services\RingkasanPesananService;
use App\Filament\Resources\Terbitan\PesananJemaatResource;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/** Satu baris per tempat pelayanan, satu kolom per edisi tahun itu, dikelompokkan per klasis. */
class MatriksPesananJemaat extends Page
{
    protected static string $resource = PesananJemaatResource::class;

    protected string $view = 'filament.terbitan.pesanan-matriks';

    #[Url]
    public ?int $tahun = null;

    #[Url]
    public string $tampil = 'memesan';

    #[Url]
    public ?string $wilayah = null;

    #[Url]
    public string $cari = '';

    public static function canAccess(array $parameters = []): bool
    {
        return (bool) auth()->user()?->can('terbitan.lihat');
    }

    public function mount(): void
    {
        $layanan = app(RingkasanPesananService::class);
        if (! in_array($this->tahun, $layanan->daftarTahun(), true)) {
            $this->tahun = $layanan->tahunBawaan();
        }
    }

    public function getTitle(): string|Htmlable
    {
        return 'Matriks Pesanan '.$this->tahun;
    }

    public function getBreadcrumbs(): array
    {
        return [ListPesananJemaat::getUrl(['tahun' => $this->tahun]) => 'Pesanan Jemaat', 'Matriks'];
    }

    public function pilihTahun(int $tahun): void
    {
        $this->tahun = $tahun;
    }

    protected function getViewData(): array
    {
        $layanan = app(RingkasanPesananService::class);
        $tampil = preg_match('/^(memesan|belum:[A-Za-z0-9._-]{1,20})$/', $this->tampil) ? $this->tampil : 'memesan';

        return [
            'm' => $layanan->matriks((int) $this->tahun, $tampil, $this->wilayah ?: null, $this->cari),
            'daftarTahun' => $layanan->daftarTahun(),
            'tahunAktif' => (int) $this->tahun,
            'urlRingkasan' => ListPesananJemaat::getUrl(['tahun' => $this->tahun]),
        ];
    }
}
