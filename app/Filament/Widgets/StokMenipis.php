<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\BahanBakus\Actions\StokActions;
use App\Models\BahanBaku;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class StokMenipis extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('produksi.lihat') && BahanBaku::menipis()->exists();
    }

    public function table(Table $table): Table
    {
        $angka = fn ($s) => rtrim(rtrim(number_format((float) $s, 2, ',', '.'), '0'), ',');

        return $table
            ->heading('Stok bahan menipis')
            ->query(BahanBaku::query()->menipis())
            ->paginated(false)
            ->columns([
                TextColumn::make('nama'),
                TextColumn::make('stok')->formatStateUsing(fn ($state, $record) => $angka($state).' '.$record->satuan)->color('danger')->weight('bold'),
                TextColumn::make('stok_minimum')->label('Minimum')->formatStateUsing(fn ($state, $record) => $angka($state).' '.$record->satuan),
            ])
            ->recordActions([StokActions::masuk()]);
    }
}
