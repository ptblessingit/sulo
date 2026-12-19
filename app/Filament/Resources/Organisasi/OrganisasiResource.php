<?php

namespace App\Filament\Resources\Organisasi;

use App\Filament\Resources\Organisasi\Pages\ListOrganisasi;
use App\Models\Organisasi;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Daftar salinan organisasi dari SIMPEG (atau SIGET). Hanya baca; perubahan datang dari sinkronisasi. */
class OrganisasiResource extends Resource
{
    protected static ?string $model = Organisasi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?string $modelLabel = 'organisasi';

    protected static ?string $pluralModelLabel = 'organisasi';

    protected static ?string $navigationLabel = 'Organisasi';

    protected static string|UnitEnum|null $navigationGroup = 'Administrasi';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'organisasi';

    protected static ?string $recordTitleAttribute = 'nama';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('kode')->searchable()->sortable()->placeholder('–'),
                TextColumn::make('nama')->searchable()->sortable()->description(fn (Organisasi $r) => $r->nama_singkat),
                TextColumn::make('jenis')->badge()->sortable()->formatStateUsing(fn (Organisasi $r) => $r->jenis_nama ?: $r->jenis),
                TextColumn::make('induk.nama')->label('Induk')->placeholder('–')->searchable(),
                TextColumn::make('alamat.kabupaten')->label('Alamat')->placeholder('belum ada')
                    ->description(fn (Organisasi $r) => $r->alamat ? str($r->alamat->lengkap)->limit(60) : null)->toggleable(),
                TextColumn::make('urutan')->sortable()->alignEnd()->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('aktif')->boolean()->tooltip(fn (Organisasi $r) => $r->status),
                TextColumn::make('simpeg_id')->label('ID SIMPEG')->searchable()->placeholder('–')->copyable()
                    ->description(fn (Organisasi $r) => $r->simpeg_kode)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('uid')->label('UID')->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('disinkron_pada')->label('Disinkronkan')->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('jenis')->options(fn () => Organisasi::query()->distinct()->orderBy('jenis')->get(['jenis', 'jenis_nama'])
                    ->mapWithKeys(fn ($o) => [$o->jenis => $o->jenis_nama ?: $o->jenis])->all()),
                SelectFilter::make('induk_id')->label('Induk')->relationship('induk', 'nama')->searchable(),
                TernaryFilter::make('aktif')->default(true),
                TernaryFilter::make('simpeg')->label('Terhubung ke SIMPEG')
                    ->queries(true: fn ($query) => $query->whereNotNull('simpeg_id'), false: fn ($query) => $query->whereNull('simpeg_id')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListOrganisasi::route('/')];
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('organisasi.lihat');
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
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }
}
