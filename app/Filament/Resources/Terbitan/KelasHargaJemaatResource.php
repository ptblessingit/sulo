<?php

namespace App\Filament\Resources\Terbitan;

use App\Domain\Publication\Services\CongregationPriceClassAssignmentService;
use App\Domain\Publication\Services\RingkasanPesananService;
use App\Enums\PublicationPriceClass;
use App\Filament\Resources\Terbitan\Pages\ListKelasHargaJemaat;
use App\Models\Organisasi;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Support\Izin;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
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
                TextColumn::make('nama')->label('Jemaat / tempat pelayanan')->searchable()->sortable()
                    ->description(fn (Organisasi $r) => $r->jenis === Organisasi::JENIS_JEMAAT ? null : ($r->jenis_nama ?: ($r->jenis === 'worship_place' ? 'Tempat Kebaktian' : 'Cabang Kebaktian')).' · '.$r->induk?->nama),
                TextColumn::make('nama_klasis')->label('Klasis')->state(fn (Organisasi $r) => $r->klasis()?->nama)->placeholder('–'),
                TextColumn::make('nama_wilayah')->label('Wilayah')->state(fn (Organisasi $r) => $r->wilayah()?->nama)->placeholder('–')->toggleable(),
                // Tombol Kota/Desa langsung di baris; klik tombol yang aktif untuk mengosongkan.
                ViewColumn::make('kelas_harga')->label('Kelas harga')->view('filament.terbitan.kolom-kelas-harga'),
            ])
            ->filters([
                SelectFilter::make('wilayah')->label('Wilayah')->placeholder('Semua wilayah')
                    ->options(fn () => Organisasi::where('jenis', Organisasi::JENIS_WILAYAH)->orderBy('urutan')->orderBy('nama')->pluck('nama', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $wilayah) => static::dalamKlasisAtauWilayah($q, 'induk_id', $wilayah))),
                SelectFilter::make('klasis')->label('Klasis')->searchable()->placeholder('Semua klasis')
                    ->options(fn ($livewire) => static::pilihanKlasis($livewire->tableFilters['wilayah']['value'] ?? null))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $klasis) => static::dalamKlasisAtauWilayah($q, 'id', $klasis))),
                TernaryFilter::make('aktif')->default(true),
                // Yang perlu diklasifikasi dulu: tempat pelayanan yang memesan di tahun berjalan.
                Filter::make('memesan')->label(fn () => 'Hanya yang memesan '.app(RingkasanPesananService::class)->tahunBawaan())->toggle()->default(true)
                    ->query(fn (Builder $query) => $query->whereIn('uid', PublicationEditionOrder::query()->where('quantity', '>', 0)
                        ->whereIn('publication_edition_id', PublicationEdition::where('year', app(RingkasanPesananService::class)->tahunBawaan())->select('id'))
                        ->select('organization_id'))),
            ])
            // Wilayah dan klasis selalu tampil di atas tabel; langsung diterapkan saat dipilih.
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'md' => 2, 'xl' => 4])
            ->deferFilters(false)
            ->toolbarActions([
                BulkActionGroup::make([
                    static::massal(PublicationPriceClass::City),
                    static::massal(PublicationPriceClass::Village),
                    BulkAction::make('ikut_induk')->label('Samakan C.K./T.K. dengan Jemaat induk')->icon(Heroicon::OutlinedArrowUturnUp)
                        ->authorize(fn () => static::bolehKelola())
                        ->schema([static::toggleTimpa()])
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, array $data) {
                            $h = app(CongregationPriceClassAssignmentService::class)->assignFromParent($records->pluck('uid')->all(), (bool) $data['timpa']);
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

    private static function massal(PublicationPriceClass $kelas): BulkAction
    {
        return BulkAction::make('massal_'.strtolower($kelas->value))->label('Tetapkan '.$kelas->label())
            ->authorize(fn () => static::bolehKelola())
            ->schema([static::toggleTimpa()])
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, array $data) use ($kelas) {
                $h = app(CongregationPriceClassAssignmentService::class)->assignMany($records->pluck('uid')->all(), $kelas, (bool) $data['timpa']);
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
        return (bool) auth()->user()?->can('kelas_harga.kelola');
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

    /** Tautan ke daftar kelas harga, disaring ke satu klasis dan tab "Belum". */
    /**
     * Pilihan klasis: kalau wilayah dipilih, hanya klasis di wilayah itu;
     * kalau tidak, semua klasis dikelompokkan per wilayah.
     *
     * @return array<int|string, mixed>
     */
    public static function pilihanKlasis(int|string|null $wilayahId): array
    {
        $klasis = Organisasi::where('jenis', Organisasi::JENIS_KLASIS)
            ->when($wilayahId, fn ($q) => $q->where('induk_id', $wilayahId))
            ->orderBy('urutan')->orderBy('nama')->get(['id', 'nama', 'induk_id']);

        if ($wilayahId) {
            return $klasis->pluck('nama', 'id')->all();
        }

        $wilayah = Organisasi::where('jenis', Organisasi::JENIS_WILAYAH)->pluck('nama', 'id');

        return $klasis->groupBy(fn ($k) => $wilayah[$k->induk_id] ?? 'Lainnya')
            ->map(fn ($g) => $g->pluck('nama', 'id')->all())
            ->sortKeys(SORT_NATURAL)->all();
    }

    public static function urlBelumKlasis(?int $klasisId): string
    {
        $filters = ['aktif' => ['value' => true], 'memesan' => ['isActive' => true]];
        if ($klasisId) {
            $filters['klasis'] = ['value' => (string) $klasisId];
        }

        return static::getUrl('index').'?'.http_build_query(['tab' => 'belum', 'filters' => $filters]);
    }
}
