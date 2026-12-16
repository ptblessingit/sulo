<?php

namespace App\Filament\Resources\Terbitan;

use App\Domain\Publication\Services\CongregationPriceClassAssignmentService;
use App\Enums\PublicationPriceClass;
use App\Filament\Resources\Terbitan\Pages\ListKelasHargaJemaat;
use App\Models\Organisasi;
use App\Support\Izin;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Kelas harga (Kota/Desa) per Jemaat, C.K., dan T.K.
 * (dari halaman "Klasifikasi Harga Jemaat" SIGET). Daftar jemaat berasal dari salinan organisasi SIGET.
 */
class KelasHargaJemaatResource extends Resource
{
    protected static ?string $model = Organisasi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $modelLabel = 'kelas harga jemaat';

    protected static ?string $pluralModelLabel = 'kelas harga jemaat';

    protected static ?string $navigationLabel = 'Kelas harga jemaat';

    protected static string|UnitEnum|null $navigationGroup = 'Terbitan & Distribusi';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'kelas-harga-jemaat';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereIn('jenis', Organisasi::JENIS_PEMESAN)
            ->with(['induk.induk.induk', 'kelasHarga']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('kode')->searchable()->sortable()->placeholder('–'),
                TextColumn::make('nama')->searchable()->sortable()
                    ->description(fn (Organisasi $r) => $r->jenis === Organisasi::JENIS_JEMAAT ? null : ($r->jenis_nama ?: $r->jenis).' · '.$r->induk?->nama),
                TextColumn::make('nama_klasis')->label('Klasis')->state(fn (Organisasi $r) => $r->klasis()?->nama)->placeholder('–'),
                TextColumn::make('nama_wilayah')->label('Wilayah')->state(fn (Organisasi $r) => $r->wilayah()?->nama)->placeholder('–')->toggleable(),
                TextColumn::make('kelasHarga.price_class')->label('Kelas harga')->badge()
                    ->formatStateUsing(fn (PublicationPriceClass $state) => $state->label())
                    ->color(fn (PublicationPriceClass $state) => $state === PublicationPriceClass::City ? 'info' : 'success')
                    ->placeholder('Belum diklasifikasi'),
            ])
            ->filters([
                SelectFilter::make('wilayah')->label('Wilayah')
                    ->options(fn () => Organisasi::where('jenis', Organisasi::JENIS_WILAYAH)->orderBy('urutan')->orderBy('nama')->pluck('nama', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $wilayah) => static::dalamKlasisAtauWilayah($q, 'induk_id', $wilayah))),
                SelectFilter::make('klasis')->label('Klasis')->searchable()
                    ->options(fn () => Organisasi::where('jenis', Organisasi::JENIS_KLASIS)->orderBy('urutan')->orderBy('nama')->pluck('nama', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $klasis) => static::dalamKlasisAtauWilayah($q, 'id', $klasis))),
                SelectFilter::make('kelas')->label('Kelas harga')
                    ->options([...PublicationPriceClass::pilihan(), 'belum' => 'Belum diklasifikasi'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'belum' => $query->whereDoesntHave('kelasHarga'),
                        default => $query->whereHas('kelasHarga', fn ($k) => $k->where('price_class', $data['value'])),
                    }),
                TernaryFilter::make('aktif')->default(true),
            ])
            ->recordActions([
                ActionGroup::make([
                    static::aksiTetapkan(PublicationPriceClass::City),
                    static::aksiTetapkan(PublicationPriceClass::Village),
                    Action::make('hapus_kelas')->label('Hapus kelas harga')->icon(Heroicon::OutlinedXMark)->color('danger')
                        ->visible(fn (Organisasi $record) => $record->kelasHarga !== null)
                        ->authorize(fn () => static::bolehKelola())
                        ->requiresConfirmation()
                        ->action(function (Organisasi $record) {
                            app(CongregationPriceClassAssignmentService::class)->clear($record->siget_id);
                            Notification::make()->success()->title("Kelas harga {$record->nama} dihapus")->send();
                        }),
                ])->label('Kelas')->icon(Heroicon::OutlinedTag)->button()->color('gray'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    static::massal(PublicationPriceClass::City),
                    static::massal(PublicationPriceClass::Village),
                    BulkAction::make('ikut_induk')->label('Samakan C.K./T.K. dengan Jemaat induk')->icon(Heroicon::OutlinedArrowUturnUp)
                        ->authorize(fn () => static::bolehKelola())
                        ->schema([static::toggleTimpa()])
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, array $data) {
                            $h = app(CongregationPriceClassAssignmentService::class)->assignFromParent($records->pluck('siget_id')->all(), (bool) $data['timpa']);
                            $baris = ["{$h['ditetapkan']} unit disamakan dengan Jemaat induk."];
                            $h['dilewati'] && $baris[] = "{$h['dilewati']} dilewati karena sudah terklasifikasi.";
                            $h['tanpa_induk'] && $baris[] = "{$h['tanpa_induk']} dilewati karena Jemaat induknya belum diklasifikasi.";
                            $h['bukan_cabang'] && $baris[] = "{$h['bukan_cabang']} dilewati karena bukan C.K./T.K.";
                            Notification::make()->success()->title('Klasifikasi massal selesai')->body(implode("\n", $baris))->send();
                        }),
                ])->label('Tetapkan kelas untuk yang dipilih'),
            ]);
    }

    /** Organisasi pemesan di bawah klasis/wilayah tertentu. $kolom 'id' = klasis, 'induk_id' = wilayah. */
    private static function dalamKlasisAtauWilayah(Builder $q, string $kolom, int|string $id): Builder
    {
        return $q->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('jenis', Organisasi::JENIS_JEMAAT)->whereHas('induk', fn ($k) => $k->where($kolom, $id)))
            ->orWhere(fn ($q) => $q->whereIn('jenis', Organisasi::JENIS_CABANG)->whereHas('induk.induk', fn ($k) => $k->where($kolom, $id))));
    }

    private static function aksiTetapkan(PublicationPriceClass $kelas): Action
    {
        return Action::make('tetapkan_'.strtolower($kelas->value))->label('Tetapkan '.$kelas->label())
            ->icon($kelas === PublicationPriceClass::City ? Heroicon::OutlinedBuildingOffice2 : Heroicon::OutlinedHome)
            ->visible(fn (Organisasi $record) => $record->kelasHarga?->price_class !== $kelas)
            ->authorize(fn () => static::bolehKelola())
            ->action(function (Organisasi $record) use ($kelas) {
                app(CongregationPriceClassAssignmentService::class)->assign($record->siget_id, $kelas, ['source' => 'manual']);
                Notification::make()->success()->title("{$record->nama}: {$kelas->label()}")->send();
            });
    }

    private static function massal(PublicationPriceClass $kelas): BulkAction
    {
        return BulkAction::make('massal_'.strtolower($kelas->value))->label('Tetapkan '.$kelas->label())
            ->authorize(fn () => static::bolehKelola())
            ->schema([static::toggleTimpa()])
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, array $data) use ($kelas) {
                $h = app(CongregationPriceClassAssignmentService::class)->assignMany($records->pluck('siget_id')->all(), $kelas, (bool) $data['timpa']);
                Notification::make()->success()->title('Klasifikasi massal selesai')
                    ->body("{$h['ditetapkan']} unit ditetapkan sebagai {$kelas->label()}.".($h['dilewati'] ? " {$h['dilewati']} dilewati karena sudah terklasifikasi." : ''))
                    ->send();
            });
    }

    private static function toggleTimpa(): Toggle
    {
        return Toggle::make('timpa')->label('Timpa kelas yang sudah ada')->default(false)
            ->helperText('Bila tidak dicentang, jemaat yang sudah punya kelas harga dilewati.');
    }

    public static function getPages(): array
    {
        return ['index' => ListKelasHargaJemaat::route('/')];
    }

    public static function bolehKelola(): bool
    {
        return (bool) auth()->user()?->can('harga_terbitan.kelola');
    }

    public static function canViewAny(): bool
    {
        return Izin::bolehLihatTerbitan();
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
