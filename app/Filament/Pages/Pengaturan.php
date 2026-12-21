<?php

namespace App\Filament\Pages;

use App\Models\Pengaturan as PengaturanModel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class Pengaturan extends Page
{
    protected string $view = 'filament.pages.pengaturan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Master data';

    protected static ?int $navigationSort = 9;

    protected static ?string $title = 'Pengaturan';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('pengaturan.kelola');
    }

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(PengaturanModel::aktif()->toArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(2)->components([
            TextInput::make('nama_perusahaan')->required(),
            FileUpload::make('logo')->image()->disk('public')->directory('logo')->helperText('Tampil di kop surat penawaran dan invoice.'),
            Textarea::make('alamat_perusahaan')->label('Alamat (untuk kop surat)')->rows(2),
            TextInput::make('telepon_perusahaan')->label('Telepon/WA (untuk kop surat)'),
            Textarea::make('rekening_bank')->label('Rekening pembayaran')->rows(2)->placeholder("BRI 0000-00-000000-00-0\na.n. PT SULO")
                ->helperText('Baris pertama tampil menonjol di invoice; baris berikutnya di bawahnya.'),
            TextInput::make('masa_berlaku_penawaran_hari')->label('Masa berlaku penawaran')->integer()->minValue(1)->suffix('hari'),
            TextInput::make('jatuh_tempo_invoice_hari')->label('Jatuh tempo invoice terbitan')->integer()->minValue(0)->maxValue(365)->suffix('hari setelah terbit'),
            TextInput::make('penanda_tangan_invoice')->label('Penanda tangan invoice')->maxLength(120)->placeholder('Nama petugas keuangan'),
            Select::make('kertas_dot_matrix')->label('Kertas dot matrix')->options([
                'SETENGAH' => 'Continuous 9,5 × 5,5 inci (setengah)',
                'PENUH' => 'Continuous 9,5 × 11 inci (penuh)',
            ])->required(),
            Radio::make('metode_alokasi_overhead')->label('Metode alokasi overhead')->live()->required()->options([
                'per_unit' => 'Per unit: overhead bulanan ÷ kapasitas produksi',
                'per_menit' => 'Per menit produksi: lebih adil bila tingkat kerumitan produk berbeda jauh',
            ])->columnSpanFull(),
            TextInput::make('kapasitas_produksi_per_bulan')->label('Kapasitas produksi per bulan')->integer()->minValue(1)->suffix('unit')->required(),
            TextInput::make('total_menit_produksi_per_bulan')->label('Total menit kerja produksi per bulan')->integer()->minValue(1)->suffix('menit')
                ->helperText('Contoh: 5 penjahit × 8 jam × 60 menit × 25 hari = 60.000 menit.')
                ->visible(fn (Get $get) => $get('metode_alokasi_overhead') === 'per_menit'),
            TextInput::make('ppn_persen')->label('PPN')->numeric()->minValue(0)->maxValue(100)->suffix('%')->helperText('Isi 0 bila harga tidak termasuk PPN.'),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('simpan')->label('Simpan')->action(function () {
            $data = $this->form->getState();
            PengaturanModel::aktif()->update($data);
            Notification::make()->title('Pengaturan disimpan')->success()->send();
        })];
    }
}
