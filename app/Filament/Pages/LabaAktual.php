<?php

namespace App\Filament\Pages;

use App\Models\Pesanan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use UnitEnum;

class LabaAktual extends Page
{
    protected string $view = 'filament.pages.laba-aktual';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = 'Analisis';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Laba aktual vs perkiraan';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('laporan.lihat');
    }

    protected static ?string $title = 'Laba aktual vs perkiraan';

    protected static ?string $slug = 'laba-aktual';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'dari' => now()->startOfMonth()->subMonths(2)->toDateString(),
            'sampai' => now()->toDateString(),
            'cakupan' => 'selesai',
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(3)->components([
            DatePicker::make('dari')->label('Tanggal pesanan dari')->live()->required(),
            DatePicker::make('sampai')->label('sampai')->live()->required(),
            Select::make('cakupan')->label('Pesanan')->live()->required()->native(false)->options([
                'selesai' => 'Sudah selesai/dikirim',
                'produksi' => 'Semua yang sudah dikonfirmasi',
            ]),
        ]);
    }

    public function getRingkasanProperty(): array
    {
        $status = ($this->data['cakupan'] ?? 'selesai') === 'selesai'
            ? ['selesai', 'dikirim']
            : ['dikonfirmasi', 'potong', 'bordir', 'jahit', 'selesai', 'dikirim'];

        $rows = Pesanan::with(['pelanggan', 'items'])
            ->whereIn('status', $status)
            ->whereDate('tanggal', '>=', $this->data['dari'] ?? now()->startOfMonth()->toDateString())
            ->whereDate('tanggal', '<=', $this->data['sampai'] ?? now()->toDateString())
            ->orderBy('tanggal')->get()
            ->map(fn (Pesanan $p) => ['p' => $p, 'a' => $p->analisisBiaya()]);

        $sum = fn (string $path) => $rows->sum(fn ($r) => data_get($r['a'], $path));
        $total = [
            'pendapatan' => $sum('pendapatan'),
            'laba_perkiraan' => $sum('laba_perkiraan'),
            'laba_aktual' => $sum('laba_aktual'),
            'selisih' => $sum('selisih'),
        ];
        $komponen = [];
        foreach (['bahan' => 'Bahan', 'upah' => 'Upah', 'lain' => 'Biaya lain'] as $k => $nama) {
            $kira = $k === 'lain' ? 0 : $sum("perkiraan.$k");
            $akt = $sum("aktual.$k");
            $komponen[] = ['nama' => $nama, 'perkiraan' => $kira, 'aktual' => $akt, 'selisih' => $akt - $kira];
        }

        return ['rows' => $rows, 'total' => $total, 'komponen' => $komponen];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('excel')->label('Ekspor Excel')->icon(Heroicon::OutlinedTableCells)->color('gray')
                ->action(function () {
                    $r = $this->ringkasan;

                    return response()->streamDownload(function () use ($r) {
                        $w = new Writer;
                        $w->openToFile('php://output');
                        $w->addRow(Row::fromValues(['Nomor', 'Tanggal', 'Pelanggan', 'Status', 'Pendapatan', 'Bahan perkiraan', 'Bahan aktual', 'Upah perkiraan', 'Upah aktual', 'Biaya lain', 'Overhead', 'Laba perkiraan', 'Laba aktual', 'Selisih']));
                        foreach ($r['rows'] as $x) {
                            $a = $x['a'];
                            $w->addRow(Row::fromValues([$x['p']->nomor, $x['p']->tanggal->format('d/m/Y'), $x['p']->pelanggan->nama, Pesanan::STATUS[$x['p']->status],
                                $a['pendapatan'], $a['perkiraan']['bahan'], $a['aktual']['bahan'], $a['perkiraan']['upah'], $a['aktual']['upah'], $a['aktual']['lain'],
                                $a['aktual']['overhead'], $a['laba_perkiraan'], $a['laba_aktual'], $a['selisih']]));
                        }
                        $w->close();
                    }, 'laba-aktual-vs-perkiraan.xlsx');
                }),
        ];
    }
}
