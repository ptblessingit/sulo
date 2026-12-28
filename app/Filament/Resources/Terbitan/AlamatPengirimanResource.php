<?php

namespace App\Filament\Resources\Terbitan;

use App\Domain\Publication\Services\RingkasanPesananService;
use App\Filament\Resources\Terbitan\Pages\ListAlamatPengiriman;
use App\Models\AlamatOrganisasi;
use App\Models\Organisasi;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Support\Izin;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Alamat pengiriman per Jemaat, C.K., dan T.K.: status kelengkapan dan pilihan
 * "kirim lewat Jemaat induk" untuk C.K./T.K. (tidak semua dititip ke induk).
 */
class AlamatPengirimanResource extends Resource
{
    protected static ?string $model = Organisasi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?string $modelLabel = 'alamat pengiriman';

    protected static ?string $pluralModelLabel = 'alamat pengiriman';

    protected static ?string $navigationLabel = 'Alamat pengiriman';

    protected static string|UnitEnum|null $navigationGroup = 'Terbitan & Distribusi';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'alamat-pengiriman';

    /** Status yang ditampilkan. */
    public const LENGKAP = 'lengkap';

    public const NAMA = 'nama';

    public const KOSONG = 'kosong';

    public const INDUK = 'induk';

    public const SUMBER_MANUAL = 'SULO';

    public static function getEloquentQuery(): Builder
    {
        return Organisasi::query()
            ->whereIn('jenis', Organisasi::JENIS_PEMESAN)
            ->with(['induk.induk.induk', 'induk.alamat', 'alamat']);
    }

    /** Membatasi query ke satu status (lengkap, nama, kosong, induk, atau perlu = nama + kosong). */
    public static function denganStatus(Builder $q, string $status): Builder
    {
        $induk = fn ($q) => $q->whereIn('jenis', Organisasi::JENIS_CABANG)->whereHas('alamat', fn ($a) => $a->where('lewat_induk', true));
        $bukanInduk = fn ($q) => $q->where(fn ($q) => $q->whereNotIn('jenis', Organisasi::JENIS_CABANG)
            ->orWhereDoesntHave('alamat', fn ($a) => $a->where('lewat_induk', true)));

        return match ($status) {
            self::INDUK => $induk($q),
            self::LENGKAP => $bukanInduk($q)->whereHas('alamat', fn ($a) => $a->where('kelengkapan', AlamatOrganisasi::LENGKAP)),
            self::NAMA => $bukanInduk($q)->whereHas('alamat', fn ($a) => $a->where('kelengkapan', AlamatOrganisasi::NAMA)),
            self::KOSONG => $bukanInduk($q)->whereDoesntHave('alamat', fn ($a) => $a->whereIn('kelengkapan', [AlamatOrganisasi::LENGKAP, AlamatOrganisasi::NAMA])),
            'perlu' => $bukanInduk($q)->whereDoesntHave('alamat', fn ($a) => $a->where('kelengkapan', AlamatOrganisasi::LENGKAP)),
            default => $q,
        };
    }

    public static function status(Organisasi $o): string
    {
        $a = $o->alamat;

        return match (true) {
            in_array($o->jenis, Organisasi::JENIS_CABANG, true) && (bool) $a?->lewat_induk => self::INDUK,
            $a?->kelengkapan === AlamatOrganisasi::LENGKAP => self::LENGKAP,
            $a?->kelengkapan === AlamatOrganisasi::NAMA => self::NAMA,
            default => self::KOSONG,
        };
    }

    public static function table(Table $table): Table
    {
        $label = [self::LENGKAP => 'Lengkap', self::NAMA => 'Hanya nama gereja', self::KOSONG => 'Kosong', self::INDUK => 'Lewat Jemaat induk'];
        $warna = [self::LENGKAP => 'info', self::NAMA => 'warning', self::KOSONG => 'danger', self::INDUK => 'success'];

        return $table
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('nama')->label('Jemaat / tempat pelayanan')->searchable()->sortable()
                    ->description(fn (Organisasi $r) => $r->jenis === Organisasi::JENIS_JEMAAT ? null : ($r->jenis_nama ?: ($r->jenis === 'worship_place' ? 'Tempat Kebaktian' : 'Cabang Kebaktian')).' · '.$r->induk?->nama),
                TextColumn::make('nama_klasis')->label('Klasis')->state(fn (Organisasi $r) => $r->klasis()?->nama)->placeholder('–'),
                TextColumn::make('nama_wilayah')->label('Wilayah')->state(fn (Organisasi $r) => $r->wilayah()?->nama)->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('alamat_kirim')->label('Alamat kirim')->wrap()
                    ->state(fn (Organisasi $r) => match (static::status($r)) {
                        self::INDUK => 'Dititip ke '.$r->induk?->nama,
                        self::KOSONG => 'Belum ada alamat',
                        default => Str::limit($r->alamat->lengkap, 90),
                    })
                    ->color(fn (Organisasi $r) => static::status($r) === self::KOSONG ? 'danger' : null)
                    ->description(fn (Organisasi $r) => static::status($r) === self::INDUK ? null
                        : (collect([$r->alamat?->nama_penerima, $r->alamat?->telepon])->filter()->implode(' · ') ?: null)),
                TextColumn::make('status_alamat')->label('Status')->badge()
                    ->state(fn (Organisasi $r) => $label[static::status($r)])
                    ->color(fn (Organisasi $r) => $warna[static::status($r)]),
            ])
            ->filters([
                SelectFilter::make('wilayah')->label('Wilayah')->placeholder('Semua wilayah')
                    ->options(fn () => Organisasi::where('jenis', Organisasi::JENIS_WILAYAH)->orderBy('urutan')->orderBy('nama')->pluck('nama', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $w) => KelasHargaJemaatResource::dalamKlasisAtauWilayah($q, 'induk_id', $w))),
                SelectFilter::make('klasis')->label('Klasis')->searchable()->placeholder('Semua klasis')
                    ->options(fn ($livewire) => KelasHargaJemaatResource::pilihanKlasis($livewire->tableFilters['wilayah']['value'] ?? null))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $k) => KelasHargaJemaatResource::dalamKlasisAtauWilayah($q, 'id', $k))),
                TernaryFilter::make('aktif')->default(true),
                // Yang perlu dikirimi: tempat pelayanan yang memesan di tahun berjalan.
                Filter::make('memesan')->label(fn () => 'Hanya yang memesan '.app(RingkasanPesananService::class)->tahunBawaan())->toggle()->default(true)
                    ->query(fn (Builder $query) => $query->whereIn('uid', PublicationEditionOrder::query()->where('quantity', '>', 0)
                        ->whereIn('publication_edition_id', PublicationEdition::where('year', app(RingkasanPesananService::class)->tahunBawaan())->select('id'))
                        ->select('organization_id'))),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'md' => 2, 'xl' => 4])
            ->deferFilters(false)
            ->recordAction('ubah')
            ->recordActions([static::ubahAction()]);
    }

    public static function ubahAction(): Action
    {
        return Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->button()->size('sm')
            ->color(fn (Organisasi $r) => in_array(static::status($r), [self::LENGKAP, self::INDUK], true) ? 'gray' : 'warning')
            ->authorize(fn () => static::bolehKelola())
            ->modalHeading(fn (Organisasi $r) => 'Alamat kirim · '.$r->nama)
            ->modalDescription(fn (Organisasi $r) => static::petunjuk($r))
            ->fillForm(fn (Organisasi $r) => static::isiAwal($r))
            ->schema(fn (Organisasi $r) => [
                Toggle::make('lewat_induk')->label('Kirim lewat Jemaat induk')->live()
                    ->helperText('Paket dititip ke '.($r->induk?->nama ?? 'Jemaat induk').'; alamat di bawah tidak wajib.')
                    ->visible(in_array($r->jenis, Organisasi::JENIS_CABANG, true)),
                TextInput::make('nama_penerima')->label('Nama penerima')->maxLength(255),
                TextInput::make('telepon')->label('No. HP / telepon')->tel()->maxLength(30),
                Textarea::make('alamat')->label('Alamat')->rows(2)->maxLength(1000)
                    ->required(fn (Get $get) => ! $get('lewat_induk'))
                    ->placeholder('Jalan / dusun / lembang, patokan')
                    ->helperText(fn (Get $get) => AlamatOrganisasi::hitungKelengkapan(collect([$get('alamat'), $get('desa'), $get('kecamatan'), $get('kabupaten')])->filter()->implode(', '), [$r->nama, $get('nama_penerima')]) === AlamatOrganisasi::NAMA
                        ? 'Isinya hanya nama gereja. Tambahkan desa, jalan, atau patokan supaya kurir bisa menemukan.' : null)
                    ->live(onBlur: true)
                    ->hintActions(array_filter([static::saran($r) ? Action::make('pakai_saran')->label('Pakai saran')->icon(Heroicon::OutlinedArrowDownTray)
                        ->action(function (Set $set) use ($r) {
                            $s = static::saran($r);
                            $set('alamat', $s['alamat']);
                            filled($s['nama_penerima'] ?? null) && $set('nama_penerima', $s['nama_penerima']);
                            filled($s['telepon'] ?? null) && $set('telepon', $s['telepon']);
                        }) : null])),
                Grid::make(2)->schema([
                    TextInput::make('desa')->label('Desa / kelurahan / lembang')->maxLength(255)->live(onBlur: true),
                    TextInput::make('kecamatan')->label('Kecamatan')->maxLength(255)->live(onBlur: true),
                    TextInput::make('kabupaten')->label('Kabupaten / kota')->maxLength(255)->live(onBlur: true),
                    TextInput::make('provinsi')->label('Provinsi')->maxLength(255),
                    TextInput::make('kode_pos')->label('Kode pos')->maxLength(20),
                ]),
            ])
            ->modalSubmitAction(fn (Action $action) => $action->label('Simpan alamat')->color('primary'))
            ->action(function (Organisasi $record, array $data) {
                static::simpan($record, $data);
                Notification::make()->success()->title("{$record->nama}: alamat kirim disimpan")->send();
            });
    }

    public static function simpan(Organisasi $o, array $data): AlamatOrganisasi
    {
        $kolom = ['nama_penerima', 'telepon', 'alamat', 'desa', 'kecamatan', 'kabupaten', 'provinsi', 'kode_pos'];
        $nilai = collect($data)->only($kolom)->map(fn ($v) => blank($v) ? null : trim((string) $v))->all();
        $ada = $o->alamat;
        $berubah = ! $ada || collect($kolom)->contains(fn ($k) => ($nilai[$k] ?? null) !== $ada->{$k});
        $lewat = in_array($o->jenis, Organisasi::JENIS_CABANG, true) && (bool) ($data['lewat_induk'] ?? false);

        $a = AlamatOrganisasi::updateOrCreate(['organisasi_id' => $o->id], [...$nilai, 'lewat_induk' => $lewat,
            'sumber' => $berubah ? self::SUMBER_MANUAL : $ada->sumber]);
        $o->setRelation('alamat', $a);

        return $a;
    }

    /** Isian awal: alamat yang ada; bila belum ada, saran dari formulir pesanan terakhir. */
    public static function isiAwal(Organisasi $r): array
    {
        if ($r->alamat) {
            return $r->alamat->only(['nama_penerima', 'telepon', 'alamat', 'desa', 'kecamatan', 'kabupaten', 'provinsi', 'kode_pos', 'lewat_induk']);
        }
        $k = static::kontakFormulir($r);

        return ['nama_penerima' => $k['contact_name'] ?? null, 'telepon' => $k['contact_phone'] ?? null, 'alamat' => $k['delivery_address'] ?? null, 'lewat_induk' => false];
    }

    /** Saran alamat: alamat kirim formulir pesanan terakhir, atau (C.K./T.K.) alamat Jemaat induk yang lengkap. */
    public static function saran(Organisasi $r): ?array
    {
        $k = static::kontakFormulir($r);
        if (filled($k['delivery_address'] ?? null) && trim((string) $k['delivery_address']) !== trim((string) $r->alamat?->alamat)) {
            return ['alamat' => trim((string) $k['delivery_address']), 'nama_penerima' => $k['contact_name'] ?? null, 'telepon' => $k['contact_phone'] ?? null, 'dari' => 'formulir pesanan'];
        }
        $i = $r->induk?->alamat;
        if (in_array($r->jenis, Organisasi::JENIS_CABANG, true) && $i?->kelengkapan === AlamatOrganisasi::LENGKAP) {
            return ['alamat' => $i->lengkap, 'nama_penerima' => $i->nama_penerima, 'telepon' => $i->telepon, 'dari' => 'Jemaat induk'];
        }

        return null;
    }

    public static function petunjuk(Organisasi $r): ?string
    {
        $teks = [];
        if ($s = static::saran($r)) {
            $teks[] = 'Saran dari '.$s['dari'].': '.$s['alamat'].(filled($s['nama_penerima']) ? ' ('.$s['nama_penerima'].')' : '').'.';
        }
        if ($r->alamat?->sumber) {
            $teks[] = 'Sumber sekarang: '.match ($r->alamat->sumber) {
                'SIGET_LAMA' => 'Alamat.xlsm (SIGET lama)', 'SIGET_LAMA_FORM' => 'formulir pesanan lama', self::SUMBER_MANUAL => 'diisi petugas', default => $r->alamat->sumber,
            }.'.';
        }

        return $teks ? implode(' ', $teks) : null;
    }

    private static function kontakFormulir(Organisasi $r): array
    {
        return (array) (PublicationEditionOrder::where('organization_id', $r->uid)->whereNotNull('metadata')
            ->latest('updated_at')->get()->first(fn ($p) => filled($p->metadata['public_order']['delivery_address'] ?? null) || filled($p->metadata['public_order']['contact_name'] ?? null))
            ?->metadata['public_order'] ?? []);
    }

    public static function getPages(): array
    {
        return ['index' => ListAlamatPengiriman::route('/')];
    }

    public static function bolehKelola(): bool
    {
        return (bool) auth()->user()?->can('alamat.kelola');
    }

    public static function canViewAny(): bool
    {
        return Izin::bolehLihatTerbitan() || static::bolehKelola();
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
