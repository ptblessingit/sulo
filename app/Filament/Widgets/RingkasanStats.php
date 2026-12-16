<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\AnalisisBep;
use App\Models\JenisStola;
use App\Models\Perhitungan;
use App\Models\StrategiMargin;
use App\Services\HppCalculator;
use App\Services\LaporanService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class RingkasanStats extends StatsOverviewWidget
{
    protected static ?int $sort = 4;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('hpp.lihat');
    }

    protected function getStats(): array
    {
        $calc = app(HppCalculator::class);
        $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
        $jenis = JenisStola::where('aktif', true)->get();
        $hpp = $jenis->map(fn ($j) => $calc->hitungHpp($j)['hpp']);
        $bulanIni = Perhitungan::where('created_at', '>=', now()->startOfMonth());

        $strategi = StrategiMargin::where('aktif', true)->where('nama', 'like', '%40%')->first() ?? StrategiMargin::where('aktif', true)->first();
        $bep = $strategi ? collect(app(LaporanService::class)->analisisBep($strategi)['rows'])->pluck('bep_unit')->filter() : collect();
        $bepTeks = $bep->isEmpty() ? '-' : ($bep->min() === $bep->max() ? $bep->min() : $bep->min().'–'.$bep->max()).' unit';

        return [
            Stat::make('Produk aktif', $jenis->count()),
            Stat::make('HPP rata-rata per unit', $rp($hpp->avg() ?? 0)),
            Stat::make('Overhead bulanan', $rp($calc->totalOverheadBulanan()))->description('Termasuk penyusutan mesin'),
            Stat::make('Titik impas per bulan', $bepTeks)
                ->description($strategi ? 'Per produk, '.$strategi->nama : 'Belum ada strategi margin')
                ->url(AnalisisBep::getUrl()),
            Stat::make('Penjualan dihitung bulan ini', $rp((clone $bulanIni)->sum('total_penjualan')))
                ->description('Laba '.$rp((clone $bulanIni)->sum('total_laba'))),
        ];
    }
}
