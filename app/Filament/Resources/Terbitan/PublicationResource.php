<?php

namespace App\Filament\Resources\Terbitan;

use App\Enums\PublicationCycleType;
use App\Filament\Resources\Terbitan\Pages\CreatePublication;
use App\Filament\Resources\Terbitan\Pages\EditPublication;
use App\Filament\Resources\Terbitan\Pages\ListPublications;
use App\Models\Publication;
use App\Support\Izin;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Master terbitan (dari halaman "Terbitan" SIGET). Terbitan tidak dihapus, hanya dinonaktifkan. */
class PublicationResource extends Resource
{
    protected static ?string $model = Publication::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $modelLabel = 'terbitan';

    protected static ?string $pluralModelLabel = 'terbitan';

    protected static ?string $navigationLabel = 'Terbitan';

    protected static string|UnitEnum|null $navigationGroup = 'Terbitan & Distribusi';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'terbitan';

    protected static ?string $recordTitleAttribute = 'name';

    public const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nama terbitan')->required()->maxLength(150)->placeholder('Majalah Jemaat'),
            TextInput::make('code')->label('Kode')->required()->maxLength(20)->placeholder('MJ')
                ->unique(ignoreRecord: true)->validationMessages(['unique' => 'Kode terbitan sudah digunakan.'])
                ->dehydrateStateUsing(fn (?string $state) => strtoupper(trim((string) $state))),
            Select::make('cycle_type')->label('Siklus')->options(PublicationCycleType::pilihan())->required(),
            TextInput::make('editions_per_year')->label('Edisi per tahun')->integer()->minValue(1)->maxValue(12)->default(1)->required(),
            Select::make('default_shipping_month')->label('Bulan pengiriman biasa')->options(self::BULAN)->placeholder('Tidak tetap'),
            Toggle::make('carry_forward_orders')->label('Pesanan dibawa ke edisi berikutnya')
                ->helperText('Bila aktif, jumlah pesanan jemaat di edisi sebelumnya menjadi jumlah awal edisi baru.'),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('code')->label('Kode')->badge()->searchable()->sortable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('cycle_type')->label('Siklus')->formatStateUsing(fn (PublicationCycleType $state) => $state->label()),
                TextColumn::make('editions_per_year')->label('Edisi/tahun')->alignEnd(),
                IconColumn::make('carry_forward_orders')->label('Bawa pesanan')->boolean(),
                TextColumn::make('editions_count')->label('Jumlah edisi')->counts('editions')->alignEnd(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Aktif')])
            ->recordActions([
                EditAction::make(),
                Action::make('aktifkan')
                    ->label(fn (Publication $record) => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon(fn (Publication $record) => $record->is_active ? Heroicon::OutlinedPauseCircle : Heroicon::OutlinedPlayCircle)
                    ->color(fn (Publication $record) => $record->is_active ? 'gray' : 'success')
                    ->requiresConfirmation(fn (Publication $record) => $record->is_active)
                    ->modalDescription('Terbitan nonaktif tidak muncul saat membuat edisi baru. Edisi dan data lama tetap ada.')
                    ->authorize(fn () => static::bolehKelola())
                    ->action(function (Publication $record) {
                        $record->update(['is_active' => ! $record->is_active]);
                        Notification::make()->success()->title($record->name.($record->is_active ? ' diaktifkan' : ' dinonaktifkan'))->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPublications::route('/'),
            'create' => CreatePublication::route('/create'),
            'edit' => EditPublication::route('/{record}/edit'),
        ];
    }

    public static function bolehKelola(): bool
    {
        return (bool) auth()->user()?->can('katalog.kelola');
    }

    public static function canViewAny(): bool
    {
        return Izin::bolehLihatTerbitan();
    }

    public static function canCreate(): bool
    {
        return static::bolehKelola();
    }

    public static function canEdit(Model $record): bool
    {
        return static::bolehKelola();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }
}
