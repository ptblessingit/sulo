<?php

namespace App\Filament\Resources\Terbitan;

use App\Enums\PublicationOrderChangeType;
use App\Filament\Resources\Terbitan\Pages\ListPesananJemaat;
use App\Filament\Resources\Terbitan\Pages\MatriksPesananJemaat;
use App\Models\Organisasi;
use App\Models\PublicationEditionOrder;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Daftar pesanan per Jemaat / C.K. / T.K. (hanya baca untuk sekarang).
 * Pencatatan, verifikasi, dan penguncian per klasis menyusul di tahap 2 berikutnya.
 */
class PesananJemaatResource extends Resource
{
    protected static ?string $model = PublicationEditionOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = 'pesanan jemaat';

    protected static ?string $pluralModelLabel = 'pesanan jemaat';

    protected static ?string $navigationLabel = 'Pesanan jemaat';

    protected static string|UnitEnum|null $navigationGroup = 'Terbitan & Distribusi';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'pesanan-jemaat';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['edition', 'organisasi.induk.induk.induk', 'changes'])
            ->select('publication_edition_orders.*')->selectRaw(static::waktuTerakhirSql().' as terakhir_diperbarui');
    }

    /**
     * Waktu pembaruan terakhir untuk urutan: perubahan terakhir oleh pemesan/petugas, lalu waktu kirim formulir lama,
     * lalu waktu dibuat (pemulihan tidak dihitung sebagai pembaruan).
     */
    public static function waktuTerakhirSql(): string
    {
        $kecuali = "'".implode("','", PublicationEditionOrder::SUMBER_PEMULIHAN)."'";
        $kirim = DB::connection()->getDriverName() === 'sqlite'
            ? "replace(substr(json_extract(publication_edition_orders.metadata, '$.public_order.submitted_at'), 1, 19), 'T', ' ')"
            : "replace(substr(json_unquote(json_extract(publication_edition_orders.metadata, '$.public_order.submitted_at')), 1, 19), 'T', ' ')";

        return "coalesce((select max(c.created_at) from publication_order_changes c where c.publication_edition_order_id = publication_edition_orders.id and c.source not in ({$kecuali})), {$kirim}, publication_edition_orders.created_at)";
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('terakhir_diperbarui', 'desc')
            ->columns([
                TextColumn::make('edition.code')->label('Edisi')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('organisasi.nama')->label('Jemaat / tempat pelayanan')->placeholder('Organisasi tidak ditemukan')
                    ->searchable()
                    ->description(fn (PublicationEditionOrder $r) => collect([$r->organisasi?->klasis()?->nama, $r->organisasi?->wilayah()?->nama])->filter()->implode(' · ')),
                TextColumn::make('quantity')->label('Jumlah')->alignEnd()->sortable(),
                TextColumn::make('previous_quantity')->label('Sebelumnya')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('change_type')->label('Perubahan')->badge()
                    ->formatStateUsing(fn (PublicationOrderChangeType $state) => $state->label())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('pemesan')->label('Pemesan / kontak')
                    ->state(fn (PublicationEditionOrder $r) => $r->metadata['public_order']['contact_name'] ?? null)->placeholder('–')->wrap()
                    ->description(fn (PublicationEditionOrder $r) => $r->telepon())
                    ->url(fn (PublicationEditionOrder $r) => static::tautanWa($r->telepon()), shouldOpenInNewTab: true)
                    ->tooltip(fn (PublicationEditionOrder $r) => $r->telepon() ? 'Buka WhatsApp' : null),
                TextColumn::make('terakhir_diperbarui')->label('Terakhir diperbarui')->sortable()
                    ->state(fn (PublicationEditionOrder $r) => ($w = $r->pembaruanTerakhir()['waktu']) ? $w->timezone('Asia/Makassar')->translatedFormat('j M Y · H.i').' WITA' : '–')
                    ->description(fn (PublicationEditionOrder $r) => collect([$r->pembaruanTerakhir()['lewat'], $r->pembaruanTerakhir()['oleh'] ? 'oleh '.$r->pembaruanTerakhir()['oleh'] : null])->filter()->implode(' · '))
                    ->tooltip(fn (PublicationEditionOrder $r) => $r->pembaruanTerakhir()['alasan']),
                TextColumn::make('no_hp')->label('No. HP pemesan')->state(fn (PublicationEditionOrder $r) => $r->telepon())
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('sumber')->label('Sumber awal')->state(fn (PublicationEditionOrder $r) => match ($r->metadata['public_order']['source'] ?? null) {
                    'PEMULIHAN_EXCEL' => 'Pemulihan Excel',
                    'PUBLIC_ORDER_FORM' => 'Formulir publik',
                    default => 'Petugas',
                })->badge()->color(fn (string $state) => $state === 'Formulir publik' ? 'primary' : 'gray')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('klasis')->label('Klasis')->searchable()
                    ->options(fn () => Organisasi::where('jenis', Organisasi::JENIS_KLASIS)->orderBy('urutan')->orderBy('nama')->pluck('nama', 'uid'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($query, $klasis) => $query->whereIn('organization_id', static::pemesanDiKlasis($klasis)))),
            ]);
    }

    /** wa.me untuk nomor Indonesia (08… → 628…). */
    public static function tautanWa(?string $hp): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $hp);
        if (strlen($d) < 9) {
            return null;
        }
        $d = str_starts_with($d, '0') ? '62'.substr($d, 1) : $d;

        return 'https://wa.me/'.$d;
    }

    /** UUID semua Jemaat/C.K./T.K. di bawah klasis (UUID SIGET). */
    private static function pemesanDiKlasis(string $klasisSigetId): array
    {
        $klasis = Organisasi::where('uid', $klasisSigetId)->first();
        if (! $klasis) {
            return [];
        }
        $jemaat = Organisasi::where('induk_id', $klasis->id)->pluck('id');

        return Organisasi::whereIn('jenis', Organisasi::JENIS_PEMESAN)
            ->where(fn ($q) => $q->where('induk_id', $klasis->id)->orWhereIn('induk_id', $jemaat))
            ->pluck('uid')->all();
    }

    public static function getPages(): array
    {
        return ['index' => ListPesananJemaat::route('/'), 'matriks' => MatriksPesananJemaat::route('/matriks')];
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('terbitan.lihat');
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
