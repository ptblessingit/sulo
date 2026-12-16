<?php

namespace App\Filament\Pages;

use App\Models\JenisStola;
use App\Models\Perhitungan;
use App\Models\StrategiMargin;
use App\Services\HppCalculator;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class Kalkulator extends Page
{
    protected string $view = 'filament.pages.kalkulator';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static ?string $navigationLabel = 'Kalkulator HPP';

    protected static ?string $title = 'Kalkulator HPP dan harga jual';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('hpp.hitung');
    }

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'jenis_stola_id' => JenisStola::where('aktif', true)->value('id'),
            'strategi_margin_id' => StrategiMargin::where('aktif', true)->value('id'),
            'jumlah' => 1,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(3)
            ->components([
                Select::make('jenis_stola_id')->label('Produk')
                    ->options(fn () => JenisStola::where('aktif', true)->pluck('nama', 'id'))
                    ->required()->live(),
                Select::make('strategi_margin_id')->label('Strategi margin')
                    ->options(fn () => StrategiMargin::where('aktif', true)->pluck('nama', 'id'))
                    ->required()->live(),
                TextInput::make('jumlah')->label('Jumlah pesanan')->integer()->minValue(1)->default(1)
                    ->suffix('unit')->required()->live(debounce: 400),
                Textarea::make('catatan')->label('Catatan (mis. nama jemaat atau klasis)')->columnSpanFull()->rows(2),
            ]);
    }

    /** @return array<string, mixed>|null */
    public function getHasilProperty(): ?array
    {
        $jenis = JenisStola::find($this->data['jenis_stola_id'] ?? null);
        $strategi = StrategiMargin::find($this->data['strategi_margin_id'] ?? null);
        if (! $jenis || ! $strategi) {
            return null;
        }

        return app(HppCalculator::class)->hitung($jenis, $strategi, (int) ($this->data['jumlah'] ?? 1));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('simpan')->label('Simpan perhitungan')->icon(Heroicon::OutlinedCheck)
                ->action(fn () => $this->simpan()),
        ];
    }

    public function simpan(): void
    {
        $this->form->validate();
        $h = $this->hasil;
        if (! $h) {
            return;
        }

        $p = Perhitungan::create([
            'jenis_stola_id' => $this->data['jenis_stola_id'],
            'strategi_margin_id' => $this->data['strategi_margin_id'],
            'jumlah' => $h['jumlah'],
            'biaya_bahan' => $h['biaya_bahan'],
            'biaya_upah' => $h['biaya_upah'],
            'biaya_overhead' => $h['biaya_overhead'],
            'hpp_per_unit' => $h['hpp'],
            'harga_jual_per_unit' => $h['harga_jual'],
            'laba_per_unit' => $h['laba'],
            'total_penjualan' => $h['total_penjualan'],
            'total_laba' => $h['total_laba'],
            'detail' => $h,
            'catatan' => $this->data['catatan'] ?? null,
            'user_id' => auth()->id(),
        ]);

        Notification::make()->title("Perhitungan {$p->nomor} disimpan")->success()
            ->actions([Action::make('cetak')->label('Cetak penawaran')->url(route('penawaran.pdf', $p), shouldOpenInNewTab: true)])
            ->send();
    }
}
