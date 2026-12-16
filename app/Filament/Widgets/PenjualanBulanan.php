<?php

namespace App\Filament\Widgets;

use App\Models\PesananItem;
use App\Models\StrategiMargin;
use App\Services\LaporanService;
use Filament\Widgets\ChartWidget;

class PenjualanBulanan extends ChartWidget
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('laporan.lihat');
    }

    protected static ?int $sort = 2;

    protected ?string $heading = 'Penjualan bulanan vs titik impas';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '300px';

    /** @return array{bulan: array<int, string>, unit: array<int, int>, bep: int|null} */
    public function ringkasan(): array
    {
        $mulai = now()->startOfMonth()->subMonths(5);
        $items = PesananItem::query()
            ->join('pesanan', 'pesanan.id', '=', 'pesanan_item.pesanan_id')
            ->whereNotIn('pesanan.status', ['penawaran', 'dibatalkan'])
            ->whereDate('pesanan.tanggal', '>=', $mulai->toDateString())
            ->get(['pesanan_item.jenis_stola_id', 'pesanan_item.jumlah', 'pesanan.tanggal']);

        $bulan = [];
        $unit = [];
        for ($i = 0; $i < 6; $i++) {
            $b = $mulai->copy()->addMonths($i);
            $bulan[] = $b->translatedFormat('M Y');
            $unit[] = (int) $items->filter(fn ($r) => substr((string) $r->tanggal, 0, 7) === $b->format('Y-m'))->sum('jumlah');
        }

        // Titik impas gabungan memakai komposisi produk yang benar-benar terjual.
        $strategi = StrategiMargin::where('aktif', true)->where('nama', 'like', '%40%')->first() ?? StrategiMargin::where('aktif', true)->first();
        $bep = null;
        if ($strategi) {
            $porsi = $items->groupBy('jenis_stola_id')->map(fn ($g) => (int) $g->sum('jumlah'))->all();
            $analisis = app(LaporanService::class)->analisisBep($strategi, 0, $porsi);
            $bep = $analisis['campuran']['bep_total'] ?? collect($analisis['rows'])->pluck('bep_unit')->filter()->avg();
            $bep = $bep !== null ? (int) ceil($bep) : null;
        }

        return ['bulan' => $bulan, 'unit' => $unit, 'bep' => $bep];
    }

    public function getDescription(): ?string
    {
        $bep = $this->ringkasan()['bep'];

        return $bep ? "Garis putus-putus: titik impas {$bep} unit per bulan. Batang marun pekat berarti bulan itu sudah melewati titik impas." : 'Titik impas belum bisa dihitung.';
    }

    protected function getData(): array
    {
        ['bulan' => $bulan, 'unit' => $unit, 'bep' => $bep] = $this->ringkasan();
        $warna = array_map(fn ($u) => $bep && $u >= $bep ? '#7A1F2B' : '#E5C9D0', $unit);

        $data = [
            'datasets' => [
                ['type' => 'bar', 'label' => 'Unit terjual', 'data' => $unit, 'backgroundColor' => $warna, 'borderRadius' => 6, 'order' => 2],
            ],
            'labels' => $bulan,
        ];
        if ($bep) {
            $data['datasets'][] = ['type' => 'line', 'label' => "Titik impas {$bep} unit", 'data' => array_fill(0, count($bulan), $bep),
                'borderColor' => '#6B7280', 'borderDash' => [6, 4], 'borderWidth' => 2, 'pointRadius' => 0, 'fill' => false, 'order' => 1];
        }

        return $data;
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['position' => 'top', 'align' => 'end']],
            'scales' => ['y' => ['beginAtZero' => true, 'grid' => ['color' => '#F3F4F6']], 'x' => ['grid' => ['display' => false]]],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
