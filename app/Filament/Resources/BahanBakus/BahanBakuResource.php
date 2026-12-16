<?php

namespace App\Filament\Resources\BahanBakus;

use App\Filament\Concerns\DijagaIzin;
use App\Filament\Resources\BahanBakus\Pages\CreateBahanBaku;
use App\Filament\Resources\BahanBakus\Pages\EditBahanBaku;
use App\Filament\Resources\BahanBakus\Pages\ListBahanBakus;
use App\Filament\Resources\BahanBakus\Schemas\BahanBakuForm;
use App\Filament\Resources\BahanBakus\Tables\BahanBakusTable;
use App\Models\BahanBaku;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class BahanBakuResource extends Resource
{
    use DijagaIzin;

    protected static ?string $model = BahanBaku::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $modelLabel = 'bahan baku';

    protected static ?string $pluralModelLabel = 'bahan baku';

    protected static ?string $navigationLabel = 'Bahan baku';

    protected static string|\UnitEnum|null $navigationGroup = 'Master data';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'bahan-baku';

    protected static ?string $recordTitleAttribute = 'nama';

    public static function getNavigationBadge(): ?string
    {
        $n = BahanBaku::menipis()->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Bahan dengan stok menipis';
    }

    public static function form(Schema $schema): Schema
    {
        return BahanBakuForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BahanBakusTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\MutasiStokRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBahanBakus::route('/'),
            'create' => CreateBahanBaku::route('/create'),
            'edit' => EditBahanBaku::route('/{record}/edit'),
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
