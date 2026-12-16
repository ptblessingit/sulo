<?php

namespace App\Filament\Resources\BahanBakus\Actions;

use App\Models\BahanBaku;
use App\Models\MutasiStok;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

class StokActions
{
    private static function angka(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
    }

    public static function masuk(): Action
    {
        return Action::make('stok_masuk')->label('Stok masuk')->icon(Heroicon::OutlinedArrowDownTray)->color('success')
            ->visible(fn (BahanBaku $record) => $record->lacak_stok)
            ->authorize(fn () => (bool) auth()->user()?->can('stok.catat'))
            ->modalHeading(fn (BahanBaku $record) => "Stok masuk: {$record->nama}")
            ->schema([
                DatePicker::make('tanggal')->default(now())->required(),
                TextInput::make('jumlah')->numeric()->minValue(0.0001)->required()->suffix(fn (BahanBaku $record) => $record->satuan),
                TextInput::make('harga_satuan')->label('Harga beli per satuan')->numeric()->minValue(0)->prefix('Rp')
                    ->default(fn (BahanBaku $record) => (float) $record->harga_per_satuan)->required(),
                Toggle::make('perbarui_harga')->label('Jadikan harga ini harga bahan untuk perhitungan HPP')->default(true),
                TextInput::make('keterangan')->placeholder('Nama toko, nomor nota'),
            ])
            ->action(function (BahanBaku $record, array $data) {
                MutasiStok::create([
                    'bahan_baku_id' => $record->id, 'tanggal' => $data['tanggal'], 'tipe' => 'masuk',
                    'jumlah' => abs((float) $data['jumlah']), 'harga_satuan' => $data['harga_satuan'], 'keterangan' => $data['keterangan'] ?? null,
                ]);
                if ($data['perbarui_harga'] && (float) $data['harga_satuan'] !== (float) $record->harga_per_satuan) {
                    $record->update(['harga_per_satuan' => $data['harga_satuan']]);
                }
                $record->refresh();
                Notification::make()->title("Stok {$record->nama} sekarang ".self::angka((float) $record->stok)." {$record->satuan}")->success()->send();
            });
    }

    public static function penyesuaian(): Action
    {
        return Action::make('penyesuaian')->label('Penyesuaian (stok opname)')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
            ->visible(fn (BahanBaku $record) => $record->lacak_stok)
            ->authorize(fn () => (bool) auth()->user()?->can('stok.catat'))
            ->modalHeading(fn (BahanBaku $record) => "Stok opname: {$record->nama}")
            ->modalDescription(fn (BahanBaku $record) => 'Stok di aplikasi: '.self::angka((float) $record->stok)." {$record->satuan}. Isi jumlah hasil hitung fisik di gudang.")
            ->schema([
                TextInput::make('stok_fisik')->label('Stok fisik')->numeric()->minValue(0)->required()->suffix(fn (BahanBaku $record) => $record->satuan),
                TextInput::make('keterangan')->placeholder('Opname akhir bulan, barang rusak'),
            ])
            ->action(function (BahanBaku $record, array $data) {
                $selisih = (float) $data['stok_fisik'] - (float) $record->stok;
                if (abs($selisih) < 0.00001) {
                    Notification::make()->title('Stok sudah sesuai')->send();

                    return;
                }
                MutasiStok::create([
                    'bahan_baku_id' => $record->id, 'tipe' => 'penyesuaian', 'jumlah' => $selisih,
                    'harga_satuan' => $record->harga_per_satuan, 'keterangan' => $data['keterangan'] ?: 'Stok opname',
                ]);
                Notification::make()->title('Stok disesuaikan '.($selisih > 0 ? '+' : '').self::angka($selisih)." {$record->satuan}")->success()->send();
            });
    }
}
