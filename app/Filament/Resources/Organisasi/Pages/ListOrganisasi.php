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
            : 'Belum pernah disinkronkan dari SIGET.';
    }

    protected function getHeaderActions(): array
    {
        $boleh = fn () => (bool) auth()->user()?->can('organisasi.sinkron');
        $paksa = Checkbox::make('paksa')->label('Lanjutkan walau banyak organisasi akan dinonaktifkan')
            ->helperText('Centang hanya bila sinkronisasi sebelumnya ditolak dan Anda yakin datanya lengkap.');

        return [
            Action::make('sinkronApi')->label('Sinkronkan dari SIGET')->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn () => $boleh() && filled(config('services.siget.url')))
                ->schema([$paksa])
                ->action(fn (array $data, SumberOrganisasi $sumber) => $this->sinkron(fn () => $sumber->dariApi(), 'api', (bool) ($data['paksa'] ?? false))),
            Action::make('sinkronBerkas')->label('Sinkronkan dari berkas')->icon(Heroicon::OutlinedArrowUpTray)
                ->color(filled(config('services.siget.url')) ? 'gray' : 'primary')
                ->visible($boleh)
                ->modalDescription('Unggah ekspor organisasi dari SIGET (CSV atau JSON) yang berisi SEMUA organisasi. Kolom: siget_id, kode, nama, jenis, induk_siget_id, aktif.')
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

    private function sinkron(callable $baca, string $sumber, bool $paksa): void
    {
        abort_unless(auth()->user()?->can('organisasi.sinkron'), 403);

        try {
            $hasil = app(SinkronOrganisasiService::class)->jalankan($baca(), $sumber, auth()->user(), $paksa);
        } catch (SinkronOrganisasiGagal $e) {
            Notification::make()->danger()->persistent()
                ->title('Sinkronisasi dibatalkan, tidak ada yang diubah')
                ->body(implode("\n", array_slice($e->galat, 0, 10)).(count($e->galat) > 10 ? "\n… dan ".(count($e->galat) - 10).' masalah lain.' : ''))
                ->send();

            return;
        }

        Notification::make()->success()->title('Data organisasi diperbarui')
            ->body("{$hasil->jumlah_baris} dibaca, {$hasil->jumlah_baru} baru, {$hasil->jumlah_diubah} diubah, {$hasil->jumlah_dinonaktifkan} dinonaktifkan.")
            ->send();
    }
}
