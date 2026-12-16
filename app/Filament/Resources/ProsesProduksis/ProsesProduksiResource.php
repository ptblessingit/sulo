<?php

namespace App\Filament\Resources\ProsesProduksis;

use App\Filament\Concerns\DijagaIzin;
use App\Filament\Resources\ProsesProduksis\Pages\CreateProsesProduksi;
use App\Filament\Resources\ProsesProduksis\Pages\EditProsesProduksi;
use App\Filament\Resources\ProsesProduksis\Pages\ListProsesProduksis;
use App\Filament\Resources\ProsesProduksis\Schemas\ProsesProduksiForm;
use App\Filament\Resources\ProsesProduksis\Tables\ProsesProduksisTable;
use App\Models\ProsesProduksi;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ProsesProduksiResource extends Resource
{
    use DijagaIzin;

    protected static ?string $model = ProsesProduksi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $modelLabel = 'proses produksi';

    protected static ?string $pluralModelLabel = 'proses produksi';

    protected static ?string $navigationLabel = 'Proses produksi';

    protected static string|\UnitEnum|null $navigationGroup = 'Master data';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'proses-produksi';

    protected static ?string $recordTitleAttribute = 'nama';

    public static function form(Schema $schema): Schema
    {
        return ProsesProduksiForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProsesProduksisTable::configure($table);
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
            'index' => ListProsesProduksis::route('/'),
            'create' => CreateProsesProduksi::route('/create'),
            'edit' => EditProsesProduksi::route('/{record}/edit'),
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
