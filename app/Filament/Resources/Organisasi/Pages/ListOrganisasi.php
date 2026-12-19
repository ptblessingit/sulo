<?php

namespace App\Filament\Resources\Organisasi\Pages;

use App\Filament\Resources\Organisasi\OrganisasiResource;
use App\Models\SinkronOrganisasi;
use App\Services\Organisasi\SinkronOrganisasiGagal;
use App\Services\Organisasi\SinkronOrganisasiService;
use App\Services\Organisasi\SumberOrganisasi;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;

class ListOrganisasi extends ListRecords
{
    protected static string $resource = OrganisasiResource::class;

    public function getSubheading(): ?string
    {
        $terakhir = SinkronOrganisasi::latest('id')->first();

        return $terakhir
            ? "Sinkronisasi terakhir {$terakhir->created_at->translatedFormat('j F Y H:i')} ({$terakhir->sumber}): {$terakhir->jumlah_baris} organisasi."
            : 'Belum pernah disinkronkan. Sumber utama: SIMPEG (Data Center).';
    }

    protected function getHeaderActions(): array
    {
        $boleh = fn () => (bool) auth()->user()?->can('organisasi.sinkron');
        $paksa = Checkbox::make('paksa')->label('Lanjutkan walau banyak organisasi akan dinonaktifkan')
            ->helperText('Centang hanya bila sinkronisasi sebelumnya ditolak dan Anda yakin datanya lengkap.');

        return [
            Action::make('sinkronSimpeg')->label('Sinkronkan dari SIMPEG')->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn () => $boleh() && SumberOrganisasi::simpegSiap())
                ->schema([$paksa])
                ->modalDescription('Menyalin semua nama unit (Wilayah, Klasis, Jemaat, C.K., T.K.) dari SIMPEG. Sinkron otomatis juga berjalan setiap hari pukul 02.17 WITA.')
                ->action(fn (array $data, SumberOrganisasi $sumber) => $this->sinkron(fn () => $sumber->dariSimpeg(), 'simpeg', (bool) ($data['paksa'] ?? false), peringatan: fn () => $sumber->peringatan)),
            Action::make('sinkronApi')->label('Sinkronkan dari SIGET')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->visible(fn () => $boleh() && filled(config('services.siget.url')) && ! SumberOrganisasi::simpegSiap())
                ->schema([$paksa])
                ->modalDescription('Menyalin semua organisasi dan alamatnya dari SIGET.')
                ->action(fn (array $data, SumberOrganisasi $sumber) => $this->sinkron(fn () => $sumber->dariApi(), 'api', (bool) ($data['paksa'] ?? false), fn () => $sumber->alamatDariApi())),
            Action::make('sinkronBerkas')->label('Sinkronkan dari berkas')->icon(Heroicon::OutlinedArrowUpTray)
                ->color(filled(config('services.siget.url')) || SumberOrganisasi::simpegSiap() ? 'gray' : 'primary')
                ->visible($boleh)
                ->modalDescription('Unggah ekspor (CSV atau JSON) yang berisi SEMUA organisasi. Kolom: uid (atau siget_id/id), kode, nama, jenis, induk_uid, aktif.')
                ->schema([
                    FileUpload::make('berkas')->required()->disk('local')->directory('sinkron-organisasi')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/json', 'application/vnd.ms-excel'])
                        ->maxSize(5120),
                    $paksa,
                ])
                ->action(function (array $data, SumberOrganisasi $sumber) {
                    $path = Storage::disk('local')->path($data['berkas']);
                    try {
                        $this->sinkron(fn () => $sumber->dariBerkas($path), 'berkas: '.basename($data['berkas']), (bool) ($data['paksa'] ?? false));
                    } finally {
                        Storage::disk('local')->delete($data['berkas']);
                    }
                }),
        ];
    }

    private function sinkron(callable $baca, string $sumber, bool $paksa, ?callable $bacaAlamat = null, ?callable $peringatan = null): void
    {
        abort_unless(auth()->user()?->can('organisasi.sinkron'), 403);
        $layanan = app(SinkronOrganisasiService::class);

        try {
            $hasil = $layanan->jalankan($baca(), $sumber, auth()->user(), $paksa);
        } catch (SinkronOrganisasiGagal $e) {
            $this->gagal('Sinkronisasi dibatalkan, tidak ada yang diubah', $e);

            return;
        }

        $ringkas = "{$hasil->jumlah_baris} dibaca, {$hasil->jumlah_baru} baru, {$hasil->jumlah_diubah} diubah, {$hasil->jumlah_dinonaktifkan} dinonaktifkan.";

        if ($bacaAlamat) {
            try {
                $ringkas .= ' Alamat: '.$layanan->jalankanAlamat($bacaAlamat(), $hasil).' organisasi.';
            } catch (SinkronOrganisasiGagal $e) {
                $this->gagal('Organisasi diperbarui, tetapi alamat gagal disalin', $e);

                return;
            }
        }

        $catatan = $peringatan ? $peringatan() : [];
        if ($catatan) {
            $ringkas .= "\n".count($catatan).' peringatan: '.implode(' ', array_slice($catatan, 0, 3));
        }
        Notification::make()->success()->title('Data organisasi diperbarui')->body($ringkas)->send();
    }

    private function gagal(string $judul, SinkronOrganisasiGagal $e): void
    {
        Notification::make()->danger()->persistent()->title($judul)
            ->body(implode("\n", array_slice($e->galat, 0, 10)).(count($e->galat) > 10 ? "\n… dan ".(count($e->galat) - 10).' masalah lain.' : ''))
            ->send();
    }
}
