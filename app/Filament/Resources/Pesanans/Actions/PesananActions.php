<?php

namespace App\Filament\Resources\Pesanans\Actions;

use App\Models\BahanBaku;
use App\Models\MutasiStok;
use App\Models\Pesanan;
use App\Services\StokService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

class PesananActions
{
    /** Izin yang dibutuhkan untuk memindahkan pesanan ke status tertentu. */
    public static function izinUntukStatus(?string $status): ?string
    {
        return match ($status) {
            null => null,
            'dikonfirmasi' => 'pesanan.verifikasi',
            'dikirim' => 'pengiriman.kirim',
            'dibatalkan' => 'pesanan.batal',
            default => 'produksi.catat',
        };
    }

    private static function boleh(?string $izin): bool
    {
        return $izin !== null && (bool) auth()->user()?->can($izin);
    }

    public static function lanjut(): Action
    {
        return Action::make('lanjut')
            ->label(fn (Pesanan $record) => 'Lanjut: '.(Pesanan::STATUS[$record->statusBerikutnya()] ?? ''))
            ->icon(Heroicon::OutlinedArrowRight)->color('primary')
            ->visible(fn (Pesanan $record) => $record->status !== 'dibatalkan' && $record->statusBerikutnya() !== null)
            ->authorize(fn (Pesanan $record) => self::boleh(self::izinUntukStatus($record->statusBerikutnya())))
            ->schema([Textarea::make('catatan')->label('Catatan (opsional)')->rows(2)])
            ->modalHeading(fn (Pesanan $record) => "Pindahkan {$record->nomor} ke tahap ".Pesanan::STATUS[$record->statusBerikutnya()].'?')
            ->modalDescription(fn (Pesanan $record) => $record->statusBerikutnya() === 'potong' && ! $record->stok_dipotong
                ? 'Produksi dimulai: stok bahan akan dikurangi otomatis sesuai komposisi produk.' : null)
            ->action(function (Pesanan $record, array $data) {
                $baru = $record->statusBerikutnya();
                $record->ubahStatus($baru, $data['catatan'] ?? null);
                Notification::make()->title("{$record->nomor}: ".Pesanan::STATUS[$baru])->success()->send();
                $minus = BahanBaku::where('lacak_stok', true)->where('stok', '<', 0)->pluck('nama');
                if ($minus->isNotEmpty()) {
                    Notification::make()->title('Stok bahan minus')->warning()->persistent()
                        ->body('Catat stok masuk untuk: '.$minus->join(', ').'. Pemakaian tetap tercatat pada pesanan.')->send();
                }
            });
    }

    public static function bayar(): Action
    {
        return Action::make('bayar')->label('Catat pembayaran')->icon(Heroicon::OutlinedBanknotes)->color('success')
            ->visible(fn (Pesanan $record) => $record->status !== 'dibatalkan' && $record->sisa_bayar > 0)
            ->authorize(fn () => self::boleh('pembayaran.catat'))
            ->schema([
                TextInput::make('jumlah')->label('Jumlah dibayar')->numeric()->minValue(1)->prefix('Rp')->required()
                    ->default(fn (Pesanan $record) => $record->sisa_bayar),
                Textarea::make('catatan')->placeholder('Transfer BRI, tunai, dll.')->rows(2),
            ])
            ->action(function (Pesanan $record, array $data) {
                $record->update(['dibayar' => (float) $record->dibayar + (float) $data['jumlah']]);
                $record->catatStatus($record->status, 'Pembayaran Rp '.number_format((float) $data['jumlah'], 0, ',', '.').($data['catatan'] ? ' · '.$data['catatan'] : ''));
                Notification::make()->title('Pembayaran dicatat. Status: '.$record->status_bayar)->success()->send();
            });
    }

    public static function pakaiBahan(): Action
    {
        return Action::make('pakai_bahan')->label('Catat pemakaian bahan tambahan')->icon(Heroicon::OutlinedBeaker)->color('gray')
            ->visible(fn (Pesanan $record) => in_array($record->status, StokService::STATUS_PRODUKSI, true))
            ->authorize(fn () => self::boleh('stok.catat'))
            ->schema([
                Select::make('bahan_baku_id')->label('Bahan')->options(fn () => BahanBaku::where('aktif', true)->pluck('nama', 'id'))->searchable()->required(),
                TextInput::make('jumlah')->numeric()->minValue(0.0001)->required()->helperText('Dalam satuan bahan. Mis. kain rusak 0,5 m.'),
                TextInput::make('keterangan')->placeholder('Kain cacat, salah potong, bordir ulang'),
            ])
            ->action(function (Pesanan $record, array $data) {
                $bahan = BahanBaku::find($data['bahan_baku_id']);
                MutasiStok::create([
                    'bahan_baku_id' => $bahan->id, 'tipe' => 'keluar', 'jumlah' => -abs((float) $data['jumlah']),
                    'harga_satuan' => $bahan->harga_per_satuan, 'pesanan_id' => $record->id,
                    'keterangan' => "Tambahan {$record->nomor}".($data['keterangan'] ? ': '.$data['keterangan'] : ''),
                ]);
                Notification::make()->title("Pemakaian {$bahan->nama} dicatat")->success()->send();
            });
    }

    public static function penawaran(): Action
    {
        return Action::make('penawaran_pdf')->label('Surat penawaran')->icon(Heroicon::OutlinedDocumentText)->color('gray')
            ->authorize(fn () => self::boleh('pesanan.lihat'))
            ->url(fn (Pesanan $record) => route('pesanan.penawaran', $record))->openUrlInNewTab();
    }

    public static function invoice(): Action
    {
        return Action::make('invoice_pdf')->label('Invoice')->icon(Heroicon::OutlinedReceiptPercent)->color('gray')
            ->visible(fn (Pesanan $record) => ! in_array($record->status, ['penawaran', 'dibatalkan'], true))
            ->authorize(fn () => self::boleh('invoice.lihat'))
            ->url(fn (Pesanan $record) => route('pesanan.invoice', $record))->openUrlInNewTab();
    }

    public static function batal(): Action
    {
        return Action::make('batal')->label('Batalkan')->icon(Heroicon::OutlinedXCircle)->color('danger')
            ->visible(fn (Pesanan $record) => ! in_array($record->status, ['dikirim', 'dibatalkan'], true))
            ->authorize(fn () => self::boleh('pesanan.batal'))
            ->requiresConfirmation()->schema([Textarea::make('catatan')->label('Alasan')->rows(2)])
            ->action(function (Pesanan $record, array $data) {
                $record->ubahStatus('dibatalkan', $data['catatan'] ?? null);
            });
    }
}
