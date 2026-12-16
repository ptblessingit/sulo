<?php

namespace App\Filament\Widgets;

use App\Models\JenisStola;
use App\Services\HppCalculator;
use Filament\Widgets\ChartWidget;

class HppChart extends ChartWidget
{
    protected static ?int $sort = 5;

    protected ?string $heading = 'HPP dan harga jual (markup 40%) per produk';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '320px';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('hpp.lihat');
    }

    protected function getData(): array
    {
        $calc = app(HppCalculator::class);
        $jenis = JenisStola::where('aktif', true)->orderBy('kode')->get();
        $hpp = $jenis->map(fn ($j) => $calc->hitungHpp($j)['hpp']);

        return [
            'datasets' => [
                ['label' => 'HPP', 'data' => $hpp->values(), 'backgroundColor' => '#D1D5DB'],
                ['label' => 'Harga jual (markup 40%)', 'data' => $hpp->map(fn ($h) => $calc->hargaJual($h, 'markup', 40))->values(), 'backgroundColor' => '#7A1F2B'],
            ],
            'labels' => $jenis->pluck('nama'),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
