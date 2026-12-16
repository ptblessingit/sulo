<?php

namespace App\Filament\Resources\StrategiMargins;

use App\Filament\Concerns\DijagaIzin;
use App\Filament\Resources\StrategiMargins\Pages\CreateStrategiMargin;
use App\Filament\Resources\StrategiMargins\Pages\EditStrategiMargin;
use App\Filament\Resources\StrategiMargins\Pages\ListStrategiMargins;
use App\Filament\Resources\StrategiMargins\Schemas\StrategiMarginForm;
use App\Filament\Resources\StrategiMargins\Tables\StrategiMarginsTable;
use App\Models\StrategiMargin;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class StrategiMarginResource extends Resource
{
    use DijagaIzin;

    protected static ?string $model = StrategiMargin::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $modelLabel = 'strategi margin';

    protected static ?string $pluralModelLabel = 'strategi margin';

    protected static ?string $navigationLabel = 'Strategi margin';

    protected static string|\UnitEnum|null $navigationGroup = 'Master data';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'strategi-margin';

    protected static ?string $recordTitleAttribute = 'nama';

    public static function form(Schema $schema): Schema
    {
        return StrategiMarginForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StrategiMarginsTable::configure($table);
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
            'index' => ListStrategiMargins::route('/'),
            'create' => CreateStrategiMargin::route('/create'),
            'edit' => EditStrategiMargin::route('/{record}/edit'),
        ];
    }

    protected static function izinLihat(): string
    {
        return 'produksi.lihat';
    }

    protected static function izinKelola(): string
    {
        return 'margin.kelola';
    }
}
