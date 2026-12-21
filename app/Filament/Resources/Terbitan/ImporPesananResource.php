<?php

namespace App\Filament\Resources\Terbitan;

use App\Filament\Resources\Terbitan\Pages\ListImporPesanan;
use App\Filament\Resources\Terbitan\Pages\ViewImporPesanan;
use App\Filament\Resources\Terbitan\RelationManagers\BarisImporRelationManager;
use App\Models\ImporPesanan;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Pemulihan pesanan terbitan dari ekspor Excel "Daftar Pemesan" SIGET (insiden Biznet, Des 2026). */
class ImporPesananResource extends Resource
{
    protected static ?string $model = ImporPesanan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?string $modelLabel = 'impor pesanan';

    protected static ?string $pluralModelLabel = 'impor pesanan dari Excel';

    protected static ?string $navigationLabel = 'Impor pesanan (Excel)';

    protected static string|UnitEnum|null $navigationGroup = 'Terbitan & Distribusi';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'impor-pesanan';

    protected static ?string $recordTitleAttribute = 'nama_berkas';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('nama_berkas')->label('Berkas')->description(fn (ImporPesanan $r) => $r->keterangan_berkas)->wrap(),
                TextColumn::make('jumlah_baris')->label('Baris')->alignEnd(),
                TextColumn::make('tersimpan')->label('Tersimpan')->alignEnd()
                    ->state(fn (ImporPesanan $r) => $r->baris()->where('status', 'TERSIMPAN')->count()),
                TextColumn::make('perlu_tinjau')->label('Perlu ditinjau')->alignEnd()->color('warning')
                    ->state(fn (ImporPesanan $r) => $r->baris()->whereIn('status', ['RAGU', 'TIDAK_COCOK'])->count()),
                TextColumn::make('user.name')->label('Diunggah oleh')->description(fn (ImporPesanan $r) => $r->created_at?->translatedFormat('j M Y H:i')),
            ])
            ->recordActions([ViewAction::make()->label('Buka')]);
    }

    public static function getRelations(): array
    {
        return [BarisImporRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListImporPesanan::route('/'),
            'view' => ViewImporPesanan::route('/{record}'),
        ];
    }

    public static function bolehKelola(): bool
    {
        return (bool) auth()->user()?->can('terbitan_pesanan.catat');
    }

    public static function canViewAny(): bool
    {
        return static::bolehKelola();
    }

    public static function canView(Model $record): bool
    {
        return static::bolehKelola();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::bolehKelola() && ! $record->baris()->where('status', 'TERSIMPAN')->exists();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }
}
