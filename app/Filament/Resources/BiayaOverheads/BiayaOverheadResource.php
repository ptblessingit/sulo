<?php

namespace App\Filament\Resources\BiayaOverheads;

use App\Filament\Concerns\DijagaIzin;
use App\Filament\Resources\BiayaOverheads\Pages\CreateBiayaOverhead;
use App\Filament\Resources\BiayaOverheads\Pages\EditBiayaOverhead;
use App\Filament\Resources\BiayaOverheads\Pages\ListBiayaOverheads;
use App\Filament\Resources\BiayaOverheads\Schemas\BiayaOverheadForm;
use App\Filament\Resources\BiayaOverheads\Tables\BiayaOverheadsTable;
use App\Models\BiayaOverhead;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class BiayaOverheadResource extends Resource
{
    use DijagaIzin;

    protected static ?string $model = BiayaOverhead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice;

    protected static ?string $modelLabel = 'biaya overhead';

    protected static ?string $pluralModelLabel = 'biaya overhead';

    protected static ?string $navigationLabel = 'Biaya overhead';

    protected static string|\UnitEnum|null $navigationGroup = 'Master data';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'biaya-overhead';

    protected static ?string $recordTitleAttribute = 'nama';

    public static function form(Schema $schema): Schema
    {
        return BiayaOverheadForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BiayaOverheadsTable::configure($table);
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
            'index' => ListBiayaOverheads::route('/'),
            'create' => CreateBiayaOverhead::route('/create'),
            'edit' => EditBiayaOverhead::route('/{record}/edit'),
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
