<?php

namespace App\Filament\Pages;

use App\Models\JenisStola;
use App\Models\StrategiMargin;
use App\Services\LaporanService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class AnalisisBep extends Page
{
    protected string $view = 'filament.pages.analisis-bep';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Analisis';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Analisis BEP';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('hpp.lihat');
    }

    protected static ?string $title = 'Analisis titik impas (BEP)';

    protected static ?string $slug = 'analisis-bep';

    public ?array $data = [];

    public function mount(): void
    {
        $default = StrategiMargin::where('aktif', true)->where('nama', 'like', '%40%')->value('id')
            ?? StrategiMargin::where('aktif', true)->value('id');
        $this->form->fill(['strategi_margin_id' => $default, 'target_laba' => 0, 'porsi' => []]);
    }

    public function form(Schema $schema): Schema
    {
        $porsi = JenisStola::where('aktif', true)->orderBy('kode')->get()->map(
            fn (JenisStola $j) => TextInput::make("porsi.{$j->id}")->label($j->nama)->integer()->minValue(0)
                ->suffix('unit/bulan')->placeholder('0')->live(debounce: 500)
        )->all();

        return $schema->statePath('data')->components([
            Section::make()->columns(2)->schema([
                Select::make('strategi_margin_id')->label('Strategi harga jual')
                    ->options(fn () => StrategiMargin::where('aktif', true)->pluck('nama', 'id'))->required()->live(),
                TextInput::make('target_laba')->label('Target laba per bulan (opsional)')->numeric()->minValue(0)
                    ->prefix('Rp')->live(debounce: 500)->helperText('Isi untuk melihat berapa unit harus terjual agar laba ini tercapai.'),
            ]),
            Section::make('Perkiraan penjualan per bulan (opsional)')
                ->description('Isi perkiraan jumlah tiap jenis yang biasa terjual per bulan. Dipakai untuk menghitung BEP gabungan semua produk dan perkiraan laba.')
                ->columns(3)->collapsible()->schema($porsi),
        ]);
    }

    public function getAnalisisProperty(): ?array
    {
        $strategi = StrategiMargin::find($this->data['strategi_margin_id'] ?? null);

        return $strategi ? app(LaporanService::class)->analisisBep($strategi, (float) ($this->data['target_laba'] ?? 0), $this->data['porsi'] ?? []) : null;
    }

    private function query(): array
    {
        return array_filter([
            'strategi' => $this->data['strategi_margin_id'] ?? null,
            'target' => (float) ($this->data['target_laba'] ?? 0) ?: null,
            'porsi' => array_filter($this->data['porsi'] ?? []) ?: null,
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('excel')->label('Ekspor Excel')->icon(Heroicon::OutlinedTableCells)->color('gray')
                ->url(fn () => route('laporan.excel', $this->query())),
            Action::make('pdf')->label('Ekspor PDF')->icon(Heroicon::OutlinedDocumentArrowDown)
                ->url(fn () => route('laporan.pdf', $this->query()), shouldOpenInNewTab: true),
        ];
    }
}
