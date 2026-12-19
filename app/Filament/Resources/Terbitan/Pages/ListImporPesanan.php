<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Domain\Publication\Services\ImporPesananService;
use App\Enums\ImporPesananStatus;
use App\Filament\Resources\Terbitan\ImporPesananResource;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ListImporPesanan extends ListRecords
{
    protected static string $resource = ImporPesananResource::class;

    public function getSubheading(): ?string
    {
        return 'Memulihkan pesanan dari ekspor "Daftar Pemesan" SIGET. Berkas berisi nomor HP pemesan: simpan hanya di tempat terbatas.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('unggah')->label('Unggah Excel')->icon(Heroicon::OutlinedArrowUpTray)
                ->authorize(fn () => ImporPesananResource::bolehKelola())
                ->modalDescription('Pilih ekspor "Daftar Pemesan" dari SIGET (.xlsx). Baris disimpan dulu di daftar sementara, belum menjadi pesanan.')
                ->schema([
                    FileUpload::make('berkas')->label('Berkas Excel')->required()->disk('local')->directory('impor-pesanan')
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->maxSize(20480)->storeFileNamesIn('nama_asli'),
                ])
                ->action(function (array $data) {
                    $disk = Storage::disk('local');
                    try {
                        $impor = app(ImporPesananService::class)->baca($disk->path($data['berkas']), $data['nama_asli'] ?? basename($data['berkas']), auth()->user());
                    } catch (RuntimeException $e) {
                        Notification::make()->danger()->title('Berkas tidak dapat dibaca')->body($e->getMessage())->send();

                        return;
                    } finally {
                        $disk->delete($data['berkas']); // berisi data pribadi; yang perlu sudah tersimpan
                    }
                    $ringkas = app(ImporPesananService::class)->cocokkan($impor);
                    Notification::make()->success()->title("{$impor->jumlah_baris} baris dibaca")
                        ->body(collect($ringkas)->map(fn ($n, $s) => ImporPesananStatus::from($s)->label().": {$n}")->implode(', '))->send();
                    $this->redirect(ImporPesananResource::getUrl('view', ['record' => $impor]));
                }),
        ];
    }
}
