<?php

namespace App\Filament\Resources\Peran;

use App\Filament\Resources\Peran\Pages\CreatePeran;
use App\Filament\Resources\Peran\Pages\EditPeran;
use App\Filament\Resources\Peran\Pages\ListPeran;
use App\Models\Peran;
use App\Support\Izin;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Peran = kumpulan izin. Pengelola pengguna boleh melihat isinya,
 * tetapi hanya Admin yang boleh mengubah, supaya tidak ada yang menambah izin untuk dirinya sendiri.
 */
class PeranResource extends Resource
{
    protected static ?string $model = Peran::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $modelLabel = 'peran';

    protected static ?string $pluralModelLabel = 'peran';

    protected static ?string $navigationLabel = 'Peran';

    protected static string|UnitEnum|null $navigationGroup = 'Administrasi';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'peran';

    protected static ?string $recordTitleAttribute = 'nama';

    public static function form(Schema $schema): Schema
    {
        $grup = [];
        foreach (Izin::katalog() as $judul => $izin) {
            $grup[] = Section::make($judul)->compact()->schema([
                CheckboxList::make(static::kolomGrup($judul))->hiddenLabel()
                    ->options(array_combine(array_keys($izin), array_keys($izin)))
                    ->descriptions($izin)
                    ->columns(2)
                    ->bulkToggleable(),
            ]);
        }

        return $schema->components([
            TextInput::make('kode')->required()->alphaDash()->maxLength(50)->unique(ignoreRecord: true)
                ->disabled(fn (?Model $record) => $record !== null)->dehydrated(fn (?Model $record) => $record === null),
            TextInput::make('nama')->required()->maxLength(255),
            Textarea::make('keterangan')->rows(2)->columnSpanFull(),
            Toggle::make('semua_izin')->label('Semua izin (termasuk izin baru kelak)')->live()
                ->disabled(fn (?Model $record) => $record?->kode === 'admin')
                ->columnSpanFull(),
            Section::make('Izin')->columnSpanFull()
                ->visible(fn (Get $get) => ! $get('semua_izin'))
                ->schema($grup),
        ]);
    }

    public static function kolomGrup(string $judul): string
    {
        return 'izin__'.Str::slug($judul, '_');
    }

    /**
     * Memecah kolom `izin` menjadi satu daftar per grup untuk formulir.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function pecahIzin(array $data): array
    {
        foreach (Izin::katalog() as $judul => $izin) {
            $data[static::kolomGrup($judul)] = array_values(array_intersect((array) ($data['izin'] ?? []), array_keys($izin)));
        }

        return $data;
    }

    /**
     * Menggabungkan pilihan dari semua grup izin kembali ke kolom `izin`.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function gabungkanIzin(array $data): array
    {
        $izin = [];
        foreach (Izin::katalog() as $judul => $_) {
            $kolom = static::kolomGrup($judul);
            $izin = array_merge($izin, (array) ($data[$kolom] ?? []));
            unset($data[$kolom]);
        }
        $data['izin'] = ! empty($data['semua_izin']) ? [] : array_values(array_intersect(Izin::semua(), $izin));

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nama')->searchable(),
                TextColumn::make('kode')->color('gray'),
                IconColumn::make('semua_izin')->label('Semua izin')->boolean(),
                TextColumn::make('izin')->label('Jumlah izin')
                    ->state(fn (Peran $record) => $record->semua_izin ? 'semua' : count($record->izin ?? [])),
                TextColumn::make('pengguna_count')->label('Pengguna')->counts('pengguna'),
            ])
            ->recordActions([EditAction::make()->label(fn () => static::bolehUbah() ? 'Ubah' : 'Lihat')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPeran::route('/'),
            'create' => CreatePeran::route('/create'),
            'edit' => EditPeran::route('/{record}/edit'),
        ];
    }

    public static function bolehUbah(): bool
    {
        return (bool) auth()->user()?->punyaPeran('admin');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('pengguna.kelola');
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        // Halaman ubah juga dipakai untuk melihat isi peran; penyimpanan dijaga di EditPeran.
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return static::bolehUbah();
    }

    public static function canDelete(Model $record): bool
    {
        return static::bolehUbah() && $record->kode !== 'admin' && ! $record->pengguna()->exists();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }
}
