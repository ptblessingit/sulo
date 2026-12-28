<?php

namespace App\Filament\Resources\Terbitan;

use App\Domain\Publication\Services\CongregationPriceClassAssignmentService;
use App\Domain\Publication\Services\RingkasanPesananService;
use App\Enums\PublicationPriceClass;
use App\Filament\Resources\Terbitan\Pages\ListKelasHargaJemaat;
use App\Models\AlamatOrganisasi;
use App\Models\Organisasi;
use App\Models\PublicationCongregationPriceClass;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Support\Izin;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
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
use Illuminate\Support\Str;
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
            ->with(['induk.induk.induk', 'induk.alamat', 'kelasHarga.pengunci', 'alamat']);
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
                TextColumn::make('alamat_kirim')->label('Alamat kirim')->toggleable()->wrap()
                    ->state(fn (Organisasi $r) => filled($r->alamat?->alamat) ? Str::limit($r->alamat->lengkap, 60) : 'Belum ada alamat')
                    ->color(fn (Organisasi $r) => filled($r->alamat?->alamat) ? null : 'warning')
                    ->description(fn (Organisasi $r) => collect([$r->alamat?->nama_penerima, $r->alamat?->telepon])->filter()->implode(' · ') ?: null),
            ])
            ->filters([
                SelectFilter::make('wilayah')->label('Wilayah')->placeholder('Semua wilayah')
                    ->options(fn () => Organisasi::where('jenis', Organisasi::JENIS_WILAYAH)->orderBy('urutan')->orderBy('nama')->pluck('nama', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $wilayah) => static::dalamKlasisAtauWilayah($q, 'induk_id', $wilayah))),
                SelectFilter::make('klasis')->label('Klasis')->searchable()->placeholder('Semua klasis')
                    ->options(fn ($livewire) => static::pilihanKlasis($livewire->tableFilters['wilayah']['value'] ?? null))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $klasis) => static::dalamKlasisAtauWilayah($q, 'id', $klasis))),
                TernaryFilter::make('aktif')->default(true),
                SelectFilter::make('alamat')->label('Alamat')->placeholder('Semua')
                    ->options(['ada' => 'Sudah ada alamat', 'belum' => 'Belum ada alamat'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'ada' => $query->whereHas('alamat', fn ($a) => $a->whereNotNull('alamat')->where('alamat', '<>', '')),
                        'belum' => $query->whereDoesntHave('alamat', fn ($a) => $a->whereNotNull('alamat')->where('alamat', '<>', '')),
                        default => $query,
                    }),
                SelectFilter::make('kunci')->label('Kunci')->placeholder('Semua')
                    ->options(['terkunci' => 'Terkunci', 'terbuka' => 'Belum dikunci'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'terkunci' => $query->whereHas('kelasHarga', fn ($k) => $k->whereNotNull('locked_at')),
                        'terbuka' => $query->whereDoesntHave('kelasHarga', fn ($k) => $k->whereNotNull('locked_at')),
                        default => $query,
                    }),
                // Yang perlu diklasifikasi dulu: tempat pelayanan yang memesan di tahun berjalan.
                Filter::make('memesan')->label(fn () => 'Hanya yang memesan '.app(RingkasanPesananService::class)->tahunBawaan())->toggle()->default(true)
                    ->query(fn (Builder $query) => $query->whereIn('uid', PublicationEditionOrder::query()->where('quantity', '>', 0)
                        ->whereIn('publication_edition_id', PublicationEdition::where('year', app(RingkasanPesananService::class)->tahunBawaan())->select('id'))
                        ->select('organization_id'))),
            ])
            // Wilayah dan klasis selalu tampil di atas tabel; langsung diterapkan saat dipilih.
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'md' => 3, 'xl' => 6])
            ->deferFilters(false)
            ->recordActions([
                Action::make('alamat')->label('Alamat')->icon(Heroicon::OutlinedMapPin)->iconButton()
                    ->color(fn (Organisasi $r) => filled($r->alamat?->alamat) ? 'gray' : 'warning')
                    ->tooltip(fn (Organisasi $r) => filled($r->alamat?->alamat) ? 'Ubah alamat kirim' : 'Isi alamat kirim')
                    ->authorize(fn () => static::bolehKelola())
                    ->modalHeading(fn (Organisasi $r) => 'Alamat kirim · '.$r->nama)
                    ->modalDescription(fn (Organisasi $r) => static::petunjukAlamat($r))
                    ->fillForm(fn (Organisasi $r) => static::isiAwalAlamat($r))
                    ->schema([
                        TextInput::make('nama_penerima')->label('Nama penerima')->maxLength(255),
                        TextInput::make('telepon')->label('No. HP / telepon')->tel()->maxLength(30),
                        Textarea::make('alamat')->label('Alamat')->required()->rows(2)->maxLength(1000)
                            ->placeholder('Jalan / dusun / lembang, patokan'),
                        Grid::make(2)->schema([
                            TextInput::make('desa')->label('Desa / kelurahan / lembang')->maxLength(255),
                            TextInput::make('kecamatan')->label('Kecamatan')->maxLength(255),
                            TextInput::make('kabupaten')->label('Kabupaten / kota')->maxLength(255),
                            TextInput::make('provinsi')->label('Provinsi')->maxLength(255),
                            TextInput::make('kode_pos')->label('Kode pos')->maxLength(20),
                        ]),
                    ])
                    ->modalSubmitAction(fn (Action $action) => $action->label('Simpan alamat')->color('primary'))
                    ->action(function (Organisasi $record, array $data) {
                        $nilai = collect($data)->only(['nama_penerima', 'telepon', 'alamat', 'desa', 'kecamatan', 'kabupaten', 'provinsi', 'kode_pos'])
                            ->map(fn ($v) => blank($v) ? null : trim((string) $v))->all();
                        AlamatOrganisasi::updateOrCreate(['organisasi_id' => $record->id], [...$nilai, 'sumber' => static::SUMBER_ALAMAT_MANUAL]);
                        Notification::make()->success()->title("{$record->nama}: alamat disimpan")->send();
                    }),
                Action::make('riwayat')->label('Riwayat')->icon(Heroicon::OutlinedClock)->iconButton()->color('gray')
                    ->tooltip('Riwayat kelas harga')
                    ->modalHeading(fn (Organisasi $r) => 'Riwayat kelas harga · '.$r->nama)
                    ->modalContent(fn (Organisasi $r) => view('filament.terbitan.riwayat-kelas-harga', [
                        'kelas' => $r->kelasHarga, 'riwayat' => app(CongregationPriceClassAssignmentService::class)->riwayat($r->uid)]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                Action::make('buka')->label('Buka kunci')->icon(Heroicon::OutlinedLockOpen)->iconButton()->color('warning')
                    ->tooltip('Buka kunci kelas harga')
                    ->visible(fn (Organisasi $r) => static::bolehBukaKunci() && $r->kelasHarga?->terkunci())
                    ->modalHeading(fn (Organisasi $r) => 'Buka kunci · '.$r->nama)
                    ->modalDescription(fn (Organisasi $r) => static::catatanBuka([$r->uid]))
                    ->schema([static::isianAlasan()])
                    ->action(function (Organisasi $r, array $data) {
                        app(CongregationPriceClassAssignmentService::class)->bukaKunci([$r->uid], null, $data['alasan']);
                        Notification::make()->success()->title("{$r->nama}: kunci dibuka")->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('kunci')->label('Kunci kelas yang dipilih')->icon(Heroicon::OutlinedLockClosed)
                        ->authorize(fn () => static::bolehKelola())
                        ->requiresConfirmation()->modalHeading('Kunci kelas harga yang dipilih?')
                        ->modalDescription('Kelas yang dikunci tidak bisa diubah lagi dari layar ini. Membuka kunci hanya bisa oleh Admin atau Keuangan, dengan alasan.')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records) {
                            $h = app(CongregationPriceClassAssignmentService::class)->kunci($records->pluck('uid')->all());
                            Notification::make()->success()->title("{$h['dikunci']} kelas harga dikunci")
                                ->body(static::rincianKunci($h))->send();
                        }),
                    BulkAction::make('buka_kunci')->label('Buka kunci yang dipilih')->icon(Heroicon::OutlinedLockOpen)->color('warning')
                        ->authorize(fn () => static::bolehBukaKunci())
                        ->modalDescription(fn (Collection $records) => static::catatanBuka($records->pluck('uid')->all()))
                        ->schema([static::isianAlasan()])
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, array $data) {
                            $n = app(CongregationPriceClassAssignmentService::class)->bukaKunci($records->pluck('uid')->all(), null, $data['alasan']);
                            Notification::make()->success()->title("{$n} kunci kelas harga dibuka")->send();
                        }),
                ])->label('Kunci')->icon(Heroicon::OutlinedLockClosed),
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
                            $h['terkunci'] && $baris[] = "{$h['terkunci']} dilewati karena kelasnya terkunci.";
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
                    ->body("{$h['ditetapkan']} unit ditetapkan sebagai {$kelas->label()}.".($h['dilewati'] ? " {$h['dilewati']} dilewati karena sudah terklasifikasi." : '')
                        .($h['terkunci'] ? " {$h['terkunci']} dilewati karena terkunci." : ''))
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

    /** Alamat yang diisi petugas di SULO (bukan dari sinkronisasi atau pemulihan). */
    public const SUMBER_ALAMAT_MANUAL = 'SULO';

    /** Isian awal: alamat yang ada, atau kontak dari pesanan terakhir bila belum ada alamat. */
    public static function isiAwalAlamat(Organisasi $r): array
    {
        if ($r->alamat) {
            return $r->alamat->only(['nama_penerima', 'telepon', 'alamat', 'desa', 'kecamatan', 'kabupaten', 'provinsi', 'kode_pos']);
        }
        $k = (array) (PublicationEditionOrder::where('organization_id', $r->uid)->whereNotNull('metadata')->latest('updated_at')->first()?->metadata['public_order'] ?? []);

        return ['nama_penerima' => $k['contact_name'] ?? null, 'telepon' => $k['contact_phone'] ?? null, 'alamat' => $k['delivery_address'] ?? null];
    }

    public static function petunjukAlamat(Organisasi $r): ?string
    {
        $teks = [];
        if (! $r->alamat && filled(static::isiAwalAlamat($r)['alamat'] ?? null)) {
            $teks[] = 'Diisi dari kontak di formulir pesanan terakhir; periksa sebelum menyimpan.';
        }
        if ($r->alamat?->sumber) {
            $teks[] = 'Sumber sekarang: '.match ($r->alamat->sumber) {
                'SIGET_LAMA' => 'Alamat.xlsm (SIGET lama)', 'SIGET_LAMA_FORM' => 'formulir pesanan lama', self::SUMBER_ALAMAT_MANUAL => 'diisi petugas', default => $r->alamat->sumber,
            }.'.';
        }
        if (in_array($r->jenis, Organisasi::JENIS_CABANG, true) && filled($r->induk?->alamat?->alamat)) {
            $teks[] = 'Alamat Jemaat induk ('.$r->induk->nama.'): '.$r->induk->alamat->lengkap;
        }

        return $teks ? implode(' ', $teks) : null;
    }

    public static function bolehBukaKunci(): bool
    {
        return (bool) auth()->user()?->can('kelas_harga.buka_kunci');
    }

    /** @param array{dikunci: int, sudah: int, tanpa_kelas: int} $h */
    public static function rincianKunci(array $h): ?string
    {
        $baris = [];
        $h['sudah'] && $baris[] = "{$h['sudah']} sudah terkunci sebelumnya.";
        $h['tanpa_kelas'] && $baris[] = "{$h['tanpa_kelas']} belum diklasifikasi, jadi belum dikunci.";

        return $baris ? implode("\n", $baris) : null;
    }

    /** Peringatan bila yang dibuka sudah dipakai di batch terkunci: harga invoice tidak ikut berubah. */
    public static function catatanBuka(array $uids): string
    {
        $batch = PublicationCongregationPriceClass::whereIn('organization_id', $uids)
            ->where('lock_source', PublicationCongregationPriceClass::KUNCI_BATCH)->count();

        return 'Setelah dibuka, kelas bisa diubah lagi. Alasan dicatat di riwayat.'
            .($batch ? " {$batch} di antaranya terkunci karena batch klasis: harga pesanan dan invoice yang sudah dibekukan tidak ikut berubah; perubahan berlaku untuk pesanan berikutnya." : '');
    }

    private static function isianAlasan(): Textarea
    {
        return Textarea::make('alasan')->label('Alasan membuka kunci')->required()->maxLength(255)->rows(2)
            ->placeholder('Contoh: Jemaat pindah dari wilayah desa ke kota sesuai keputusan klasis');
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
