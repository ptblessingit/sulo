<?php

namespace App\Filament\Resources\Pesanans;

use App\Filament\Concerns\DijagaIzin;
use App\Filament\Resources\Pesanans\Pages\CreatePesanan;
use App\Filament\Resources\Pesanans\Pages\EditPesanan;
use App\Filament\Resources\Pesanans\Pages\ListPesanans;
use App\Filament\Resources\Pesanans\Schemas\PesananForm;
use App\Filament\Resources\Pesanans\Tables\PesanansTable;
use App\Models\Pesanan;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PesananResource extends Resource
{
    use DijagaIzin;

    protected static ?string $model = Pesanan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $modelLabel = 'pesanan';

    protected static ?string $pluralModelLabel = 'pesanan';

    protected static ?string $navigationLabel = 'Pesanan';

    protected static string|\UnitEnum|null $navigationGroup = 'Pesanan';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'nomor';

    protected static ?string $slug = 'pesanan';

    public static function getNavigationBadge(): ?string
    {
        $n = Pesanan::whereNotIn('status', ['penawaran', 'dikirim', 'dibatalkan'])->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Pesanan dalam produksi';
    }

    public static function form(Schema $schema): Schema
    {
        return PesananForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PesanansTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\StatusLogRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPesanans::route('/'),
            'create' => CreatePesanan::route('/create'),
            'edit' => EditPesanan::route('/{record}/edit'),
        ];
    }

    protected static function izinLihat(): string
    {
        return 'pesanan.lihat';
    }

    protected static function izinKelola(): string
    {
        return 'pesanan.catat';
    }
}
