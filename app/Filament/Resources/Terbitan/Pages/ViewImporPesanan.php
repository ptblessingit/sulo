<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Domain\Publication\Services\ImporPesananService;
use App\Enums\ImporPesananStatus;
use App\Filament\Resources\Terbitan\ImporPesananResource;
use App\Models\ImporPesanan;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/** @property ImporPesanan $record */
class ViewImporPesanan extends ViewRecord
{
    protected static string $resource = ImporPesananResource::class;

    public function getTitle(): string
    {
        return 'Impor: '.$this->record->nama_berkas;
    }

    public function getSubheading(): ?string
    {
        $r = app(ImporPesananService::class)->ringkas($this->record);
        $teks = collect(ImporPesananStatus::cases())->filter(fn ($s) => isset($r[$s->value]))
            ->map(fn ($s) => $s->label().': '.$r[$s->value])->implode(' · ');

        return $teks.($this->record->keterangan_berkas ? ' — dari: '.$this->record->keterangan_berkas : '');
    }

    protected function getHeaderActions(): array
    {
        $svc = fn () => app(ImporPesananService::class);

        return [
            Action::make('cocokkan')->label('Cocokkan ulang')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->authorize(fn () => ImporPesananResource::bolehKelola())
                ->action(function () use ($svc) {
                    $svc()->cocokkan($this->record);
                    Notification::make()->success()->title('Pencocokan diperbarui')->send();
                    $this->dispatch('$refresh');
                }),
            Action::make('edisi')->label('Buat edisi yang belum ada')->icon(Heroicon::OutlinedCalendarDays)->color('gray')
                ->authorize(fn () => ImporPesananResource::bolehKelola() && auth()->user()->can('katalog.kelola'))
                ->requiresConfirmation()
                ->modalDescription('Edisi yang disebut di berkas (mis. MJ-2027) dibuat sebagai Draft di bawah terbitan yang kodenya sama (MJ). Terbitan harus sudah ada.')
                ->action(function () use ($svc) {
                    $h = $svc()->buatEdisiYangKurang($this->record);
                    $n = Notification::make()->title($h['dibuat'] ? 'Edisi dibuat: '.implode(', ', $h['dibuat']) : 'Semua edisi sudah ada');
                    if ($h['tanpa_terbitan']) {
                        $n->warning()->body('Buat dulu terbitan dengan kode: '.implode(', ', $h['tanpa_terbitan']).' di menu Terbitan.');
                    } else {
                        $n->success();
                    }
                    $n->send();
                }),
            Action::make('simpan')->label('Simpan ke pesanan')->icon(Heroicon::OutlinedCheck)->color('primary')
                ->authorize(fn () => ImporPesananResource::bolehKelola())
                ->requiresConfirmation()
                ->modalDescription('Baris berstatus "Cocok" dan "Dipilih manual" menjadi pesanan jemaat. Pesanan yang sudah ada tidak ditimpa. Aman diulang.')
                ->action(function () use ($svc) {
                    $h = $svc()->simpan($this->record);
                    $baris = ["{$h['tersimpan']} pesanan disimpan."];
                    $h['sudah_ada'] && $baris[] = "{$h['sudah_ada']} sudah ada dengan jumlah sama.";
                    $h['bentrok'] && $baris[] = "{$h['bentrok']} tidak ditimpa karena jumlahnya berbeda dengan pesanan yang ada.";
                    $h['tanpa_edisi'] && $baris[] = "{$h['tanpa_edisi']} menunggu edisinya dibuat.";
                    $h['tanpa_klasis'] && $baris[] = "{$h['tanpa_klasis']} klasisnya tidak ditemukan.";
                    $h['terkunci'] && $baris[] = "{$h['terkunci']} batch klasisnya sudah dikunci.";
                    Notification::make()->success()->title('Penyimpanan selesai')->body(implode("\n", $baris))->send();
                    $this->dispatch('$refresh');
                }),
            DeleteAction::make()->label('Hapus impor')
                ->modalDescription('Menghapus daftar sementara ini (termasuk nomor HP). Hanya bisa bila belum ada baris yang tersimpan.'),
        ];
    }
}
