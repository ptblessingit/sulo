<?php

namespace App\Filament\Resources\Terbitan;

use App\Domain\Publication\Exceptions\PublicationEditionTransitionException;
use App\Domain\Publication\Services\PublicationEditionService;
use App\Enums\PublicationEditionStatus;
use App\Enums\PublicationPriceClass;
use App\Filament\Resources\Terbitan\Pages\CreatePublicationEdition;
use App\Filament\Resources\Terbitan\Pages\EditPublicationEdition;
use App\Filament\Resources\Terbitan\Pages\ListPublicationEditions;
use App\Models\Publication;
use App\Models\PublicationEdition;
use App\Support\Izin;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/** Edisi terbitan, harga per kelas, dan buka/tutup pemesanan (dari halaman "Edisi Terbitan" SIGET). */
class PublicationEditionResource extends Resource
{
    protected static ?string $model = PublicationEdition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $modelLabel = 'edisi';

    protected static ?string $pluralModelLabel = 'edisi terbitan';

    protected static ?string $navigationLabel = 'Edisi terbitan';

    protected static string|UnitEnum|null $navigationGroup = 'Terbitan & Distribusi';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'edisi-terbitan';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('publication_id')->label('Terbitan')->required()->live()
                ->options(fn (?PublicationEdition $record) => Publication::query()
                    ->where(fn ($q) => $q->where('is_active', true)->when($record, fn ($q) => $q->orWhere('id', $record->publication_id)))
                    ->orderBy('name')->pluck('name', 'id')),
            TextInput::make('year')->label('Tahun')->integer()->minValue(2000)->maxValue(2100)->default(now()->year + 1)->required()->live(),
            TextInput::make('sequence')->label('Urutan edisi dalam tahun')->integer()->minValue(1)->maxValue(12)->default(1)->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                    ->where('publication_id', $get('publication_id'))->where('year', $get('year'))->whereNull('deleted_at'))
                ->validationMessages(['unique' => 'Urutan edisi tersebut sudah digunakan untuk terbitan dan tahun yang dipilih.']),
            TextInput::make('code')->label('Kode edisi')->required()->maxLength(50)->placeholder('MJ-2027')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->whereNull('deleted_at'))
                ->validationMessages(['unique' => 'Kode edisi sudah digunakan.'])
                ->dehydrateStateUsing(fn (?string $state) => strtoupper(trim((string) $state))),
            TextInput::make('name')->label('Nama edisi')->required()->maxLength(150)->columnSpanFull()->placeholder('Majalah Jemaat 2027'),
            DatePicker::make('period_start')->label('Periode mulai'),
            DatePicker::make('period_end')->label('Periode selesai')->afterOrEqual('period_start')
                ->validationMessages(['after_or_equal' => 'Tanggal akhir periode tidak boleh sebelum tanggal mulai.']),
            DatePicker::make('planned_shipping_date')->label('Rencana tanggal kirim'),
        ]);
    }

    public static function table(Table $table): Table
    {
        $rp = fn (?int $n) => $n === null ? null : 'Rp '.number_format($n, 0, ',', '.');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['publication', 'prices']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('year')->orderBy('sequence'))
            ->columns([
                TextColumn::make('publication.code')->label('Terbitan')->badge(),
                TextColumn::make('name')->label('Edisi')->searchable(['name', 'code'])
                    ->description(fn (PublicationEdition $r) => "{$r->code} · {$r->year}, edisi ke-{$r->sequence}"),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (PublicationEditionStatus $state) => $state->label())
                    ->color(fn (PublicationEditionStatus $state) => $state->warna()),
                TextColumn::make('harga_kota')->label('Kelas Kota')->alignEnd()->placeholder('belum')
                    ->state(fn (PublicationEdition $r) => $rp($r->harga(PublicationPriceClass::City))),
                TextColumn::make('harga_desa')->label('Kelas Desa')->alignEnd()->placeholder('belum')
                    ->state(fn (PublicationEdition $r) => $rp($r->harga(PublicationPriceClass::Village))),
                TextColumn::make('planned_shipping_date')->label('Rencana kirim')->date('j M Y')->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('publication_id')->label('Terbitan')->relationship('publication', 'name'),
                SelectFilter::make('year')->label('Tahun')
                    ->options(fn () => PublicationEdition::query()->distinct()->orderByDesc('year')->pluck('year', 'year')->all()),
                SelectFilter::make('status')->options(PublicationEditionStatus::pilihan()),
            ])
            ->recordActions([
                static::aksiHarga()->iconButton()->tooltip('Atur harga'),
                static::aksiBuka()->iconButton()->tooltip('Buka pemesanan'),
                ActionGroup::make([
                    EditAction::make(),
                    static::aksiTutup(),
                    static::aksiBatal(),
                ]),
            ]);
    }

    public static function aksiHarga(): Action
    {
        return Action::make('harga')->label('Harga')->icon(Heroicon::OutlinedBanknotes)->color('gray')
            ->authorize(fn () => (bool) auth()->user()?->can('harga_terbitan.kelola'))
            ->modalHeading(fn (PublicationEdition $record) => "Harga {$record->name}")
            ->modalDescription('Kosongkan untuk menghapus harga kelas itu. Jemaat membayar sesuai kelas harganya.')
            ->fillForm(fn (PublicationEdition $record) => [
                'CITY' => $record->harga(PublicationPriceClass::City),
                'VILLAGE' => $record->harga(PublicationPriceClass::Village),
            ])
            ->schema([
                TextInput::make('CITY')->label('Harga Kelas Kota')->integer()->minValue(0)->maxValue(999999999999)->prefix('Rp'),
                TextInput::make('VILLAGE')->label('Harga Kelas Desa')->integer()->minValue(0)->maxValue(999999999999)->prefix('Rp'),
            ])
            ->action(function (PublicationEdition $record, array $data) {
                app(PublicationEditionService::class)->simpanHarga($record, $data);
                Notification::make()->success()->title('Harga edisi berhasil disimpan')->body("Harga {$record->name} telah diperbarui.")->send();
            });
    }

    public static function aksiBuka(): Action
    {
        return Action::make('buka')->label('Buka pemesanan')->icon(Heroicon::OutlinedLockOpen)->color('success')
            ->visible(fn (PublicationEdition $record) => app(PublicationEditionService::class)->bolehPindah($record, 'buka'))
            ->authorize(fn () => PublicationResource::bolehKelola())
            ->requiresConfirmation()
            ->modalDescription('Jemaat dan petugas dapat mencatat pesanan untuk edisi ini. Harga Kelas Kota dan Kelas Desa harus sudah ditetapkan.')
            ->action(fn (PublicationEdition $record) => static::jalankan(fn () => app(PublicationEditionService::class)->bukaPemesanan($record), "{$record->name} dibuka untuk pemesanan"));
    }

    public static function aksiTutup(): Action
    {
        return Action::make('tutup')->label('Tutup pemesanan')->icon(Heroicon::OutlinedLockClosed)->color('warning')
            ->visible(fn (PublicationEdition $record) => app(PublicationEditionService::class)->bolehPindah($record, 'tutup'))
            ->authorize(fn () => PublicationResource::bolehKelola())
            ->requiresConfirmation()
            ->modalDescription('Pesanan baru tidak dapat dicatat lagi. Pemesanan dapat dibuka kembali.')
            ->action(fn (PublicationEdition $record) => static::jalankan(fn () => app(PublicationEditionService::class)->tutupPemesanan($record), "Pemesanan {$record->name} ditutup"));
    }

    public static function aksiBatal(): Action
    {
        return Action::make('batal')->label('Batalkan edisi')->icon(Heroicon::OutlinedXCircle)->color('danger')
            ->visible(fn (PublicationEdition $record) => app(PublicationEditionService::class)->bolehPindah($record, 'batal'))
            ->authorize(fn () => PublicationResource::bolehKelola())
            ->requiresConfirmation()
            ->modalDescription('Edisi yang dibatalkan tidak dapat dibuka kembali.')
            ->action(fn (PublicationEdition $record) => static::jalankan(fn () => app(PublicationEditionService::class)->batalkan($record), "{$record->name} dibatalkan"));
    }

    private static function jalankan(callable $aksi, string $judul): void
    {
        try {
            $aksi();
        } catch (PublicationEditionTransitionException $e) {
            Notification::make()->danger()->title('Tidak dapat diproses')->body($e->getMessage())->send();

            return;
        }
        Notification::make()->success()->title($judul)->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPublicationEditions::route('/'),
            'create' => CreatePublicationEdition::route('/create'),
            'edit' => EditPublicationEdition::route('/{record}/edit'),
        ];
    }

    public static function canViewAny(): bool
    {
        return Izin::bolehLihatTerbitan();
    }

    public static function canCreate(): bool
    {
        return PublicationResource::bolehKelola();
    }

    public static function canEdit(Model $record): bool
    {
        return PublicationResource::bolehKelola();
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
