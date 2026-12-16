<?php

namespace App\Filament\Resources\JenisStolas;

use App\Filament\Concerns\DijagaIzin;
use App\Filament\Resources\JenisStolas\Pages\CreateJenisStola;
use App\Filament\Resources\JenisStolas\Pages\EditJenisStola;
use App\Filament\Resources\JenisStolas\Pages\ListJenisStolas;
use App\Filament\Resources\JenisStolas\Schemas\JenisStolaForm;
use App\Filament\Resources\JenisStolas\Tables\JenisStolasTable;
use App\Models\JenisStola;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class JenisStolaResource extends Resource
{
    use DijagaIzin;

    protected static ?string $model = JenisStola::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?string $modelLabel = 'produk';

    protected static ?string $pluralModelLabel = 'produk';

    protected static ?string $navigationLabel = 'Produk';

    protected static string|\UnitEnum|null $navigationGroup = 'Master data';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'jenis-stola';

    protected static ?string $recordTitleAttribute = 'nama';

    public static function form(Schema $schema): Schema
    {
        return JenisStolaForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return JenisStolasTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\KomposisiBahanRelationManager::class,
            RelationManagers\ProsesStolaRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJenisStolas::route('/'),
            'create' => CreateJenisStola::route('/create'),
            'edit' => EditJenisStola::route('/{record}/edit'),
        ];
    }

    protected static function izinLihat(): string
    {
        return 'produksi.lihat';
    }

    protected static function izinKelola(): string
    {
        return 'produksi.kelola';
    }
}
