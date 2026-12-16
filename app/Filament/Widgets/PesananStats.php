<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Pesanans\PesananResource;
use App\Models\Pesanan;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PesananStats extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('pesanan.lihat');
    }

    protected static ?int $sort = 0;

    protected ?string $heading = 'Pesanan';

    protected function getStats(): array
    {
        $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
        $produksi = Pesanan::whereIn('status', ['dikonfirmasi', 'potong', 'bordir', 'jahit']);
        $terlambat = (clone $produksi)->whereDate('tanggal_kirim', '<', today())->count();
        $aktif = Pesanan::whereNotIn('status', ['penawaran', 'dibatalkan']);
        $piutang = (clone $aktif)->get()->sum(fn ($p) => $p->sisa_bayar);
        $url = PesananResource::getUrl();

        return [
            Stat::make('Penawaran menunggu jawaban', Pesanan::where('status', 'penawaran')->count())->url($url),
            Stat::make('Dalam produksi', (clone $produksi)->count())
                ->description($terlambat ? "{$terlambat} terlambat dari target" : 'Tidak ada yang terlambat')
                ->color($terlambat ? 'danger' : 'success')->url($url),
            Stat::make('Siap dikirim/diambil', Pesanan::where('status', 'selesai')->count())->url($url),
            Stat::make('Piutang (belum dibayar)', $rp($piutang))->url($url),
        ];
    }
}
