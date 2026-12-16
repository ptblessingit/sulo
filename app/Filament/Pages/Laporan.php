<?php

namespace App\Filament\Pages;

use App\Services\HppCalculator;
use App\Services\LaporanService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use UnitEnum;

class Laporan extends Page
{
    protected string $view = 'filament.pages.laporan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Analisis';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Laporan dan analisis';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('laporan.lihat');
    }

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['dari' => now()->startOfMonth()->toDateString(), 'sampai' => now()->toDateString()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(2)->components([
            DatePicker::make('dari')->label('Dari tanggal')->live()->required(),
            DatePicker::make('sampai')->label('Sampai tanggal')->live()->required(),
        ]);
    }

    private function periode(): array
    {
        return [
            'dari' => $this->data['dari'] ?? now()->startOfMonth()->toDateString(),
            'sampai' => $this->data['sampai'] ?? now()->toDateString(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('excel')->label('Ekspor Excel')->icon(Heroicon::OutlinedTableCells)->color('gray')
                ->url(fn () => route('laporan.excel', $this->periode())),
            Action::make('pdf')->label('Ekspor PDF')->icon(Heroicon::OutlinedDocumentArrowDown)
                ->url(fn () => route('laporan.pdf', $this->periode()), shouldOpenInNewTab: true),
        ];
    }

    protected function getViewData(): array
    {
        $svc = app(LaporanService::class);
        $p = $this->periode();

        return [
            'simulasi' => $svc->simulasi(),
            'rekap' => $svc->rekapPerhitungan(Carbon::parse($p['dari']), Carbon::parse($p['sampai'])),
            'riwayat' => $svc->riwayatHarga(10),
            'overhead' => app(HppCalculator::class)->totalOverheadBulanan(),
            'markup' => LaporanService::MARKUP_SIMULASI,
        ];
    }
}
