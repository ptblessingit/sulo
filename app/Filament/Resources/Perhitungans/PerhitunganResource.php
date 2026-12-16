<?php

namespace App\Filament\Resources\Perhitungans;

use App\Filament\Concerns\DijagaIzin;
use App\Filament\Resources\Perhitungans\Pages\ListPerhitungans;
use App\Filament\Resources\Perhitungans\Schemas\PerhitunganForm;
use App\Filament\Resources\Perhitungans\Tables\PerhitungansTable;
use App\Models\Perhitungan;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PerhitunganResource extends Resource
{
    use DijagaIzin;

    protected static ?string $model = Perhitungan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = 'perhitungan';

    protected static ?string $pluralModelLabel = 'riwayat perhitungan';

    protected static ?string $navigationLabel = 'Riwayat perhitungan';

    protected static string|\UnitEnum|null $navigationGroup = 'Analisis';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'perhitungan';

    protected static ?string $recordTitleAttribute = 'nomor';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return PerhitunganForm::configure($schema);
    }

    public static function form(Schema $schema): Schema
    {
        return PerhitunganForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PerhitungansTable::configure($table);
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
            'index' => ListPerhitungans::route('/'),
        ];
    }

    protected static function izinLihat(): string
    {
        return 'hpp.lihat';
    }

    protected static function izinKelola(): string
    {
        return 'hpp.hapus';
    }
}
