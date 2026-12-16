<?php

namespace App\Filament\Resources\Mesins;

use App\Filament\Concerns\DijagaIzin;
use App\Filament\Resources\Mesins\Pages\CreateMesin;
use App\Filament\Resources\Mesins\Pages\EditMesin;
use App\Filament\Resources\Mesins\Pages\ListMesins;
use App\Filament\Resources\Mesins\Schemas\MesinForm;
use App\Filament\Resources\Mesins\Tables\MesinsTable;
use App\Models\Mesin;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class MesinResource extends Resource
{
    use DijagaIzin;

    protected static ?string $model = Mesin::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $modelLabel = 'mesin';

    protected static ?string $pluralModelLabel = 'mesin';

    protected static ?string $navigationLabel = 'Mesin';

    protected static string|\UnitEnum|null $navigationGroup = 'Master data';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'mesin';

    protected static ?string $recordTitleAttribute = 'nama';

    public static function form(Schema $schema): Schema
    {
        return MesinForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MesinsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMesins::route('/'),
            'create' => CreateMesin::route('/create'),
            'edit' => EditMesin::route('/{record}/edit'),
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
