<?php

namespace App\Filament\Pages;

use App\Domain\Publication\Services\InvoiceTerbitanService;
use App\Domain\Publication\Services\RingkasanPesananService;
use App\Domain\Publication\Services\TagihanJemaatService;
use App\Filament\Resources\Terbitan\KelasHargaJemaatResource;
use App\Models\Organisasi;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Tagihan per Jemaat/C.K./T.K.: berapa yang harus dibayar (sebelum invoice dibuat), lalu terbitkan
 * dan cetak invoice untuk satu jemaat.
 */
class TagihanJemaat extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.terbitan.tagihan-jemaat';

    protected static ?string $slug = 'tagihan-jemaat';

    protected static ?string $title = 'Tagihan per Jemaat';

    protected static ?string $navigationLabel = 'Tagihan per jemaat';

    protected static string|UnitEnum|null $navigationGroup = 'Terbitan & Distribusi';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static ?int $navigationSort = 55;

    #[Url]
    public ?int $tahun = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('invoice_terbitan.lihat');
    }

    public function mount(): void
    {
        $r = app(RingkasanPesananService::class);
        if (! in_array($this->tahun, $r->daftarTahun(), true)) {
            $this->tahun = $r->tahunBawaan();
        }
    }

    public function pilihTahun(int $tahun): void
    {
        $this->tahun = $tahun;
        $this->resetTable();
    }

    private function data(): array
    {
        return app(TagihanJemaatService::class)->semua((int) $this->tahun);
    }

    private function t(Organisasi $o): array
    {
        return $this->data()[$o->uid] ?? ['baris' => [], 'total' => 0, 'diinvoice' => 0, 'dibayar' => 0, 'perkiraan' => true, 'lengkap' => false, 'siap_invoice' => false,
            'semua_diinvoice' => false, 'invoice' => [], 'klasis_uid' => null, 'klasis_id' => null, 'tanpa_kelas' => false, 'edisi_tanpa_harga' => []];
    }

    protected function getViewData(): array
    {
        $d = collect($this->data());

        return [
            'daftarTahun' => app(RingkasanPesananService::class)->daftarTahun(), 'tahunAktif' => (int) $this->tahun,
            'ringkas' => [
                'jemaat' => $d->count(),
                'total' => (int) $d->sum('total'),
                'pasti' => (int) $d->sum(fn ($t) => collect($t['baris'])->where('dikunci', true)->sum('subtotal')),
                'kurang' => $d->filter(fn ($t) => ! $t['lengkap'])->count(),
                'tanpa_kelas' => $d->filter(fn ($t) => $t['tanpa_kelas'])->count(),
                'edisi_tanpa_harga' => $d->flatMap(fn ($t) => $t['edisi_tanpa_harga'])->unique()->sort()->values()->all(),
                'url_kelas' => KelasHargaJemaatResource::canViewAny() ? KelasHargaJemaatResource::urlBelumKlasis(null) : null,
                'diinvoice' => (int) $d->sum('diinvoice'), 'dibayar' => (int) $d->sum('dibayar'),
            ],
        ];
    }

    public function table(Table $table): Table
    {
        $rp = fn ($v) => 'Rp '.number_format((int) $v, 0, ',', '.');
        $tahun = fn () => (int) $this->tahun;

        return $table
            ->query(fn () => Organisasi::query()->whereIn('uid', PublicationEditionOrder::query()->where('quantity', '>', 0)
                ->whereIn('publication_edition_id', PublicationEdition::where('year', $tahun())->select('id'))->select('organization_id')))
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('nama')->label('Jemaat / tempat pelayanan')->searchable()->sortable()->weight('semibold')
                    ->description(fn (Organisasi $r) => ($this->t($r)['klasis'] ?? '–').($this->t($r)['kelas'] ? ' · Kelas '.($this->t($r)['kelas'] === 'CITY' ? 'Kota' : 'Desa') : ' · Belum diklasifikasi')),
                TextColumn::make('pesanan')->label('Pesanan')->state(fn (Organisasi $r) => collect($this->t($r)['baris'])->map(fn ($b) => $b['kode'].': '.$b['jumlah'].' eks')->all())
                    ->listWithLineBreaks(),
                TextColumn::make('harus_bayar')->label('Harus dibayar')->alignEnd()->weight('bold')
                    ->state(fn (Organisasi $r) => $this->t($r)['lengkap'] ? $rp($this->t($r)['total']) : ($this->t($r)['tanpa_kelas'] ? 'Kelas belum ditetapkan' : 'Harga edisi kosong'))
                    ->color(fn (Organisasi $r) => $this->t($r)['lengkap'] ? null : 'danger')
                    ->description(fn (Organisasi $r) => match (true) {
                        $this->t($r)['lengkap'] => $this->t($r)['perkiraan'] ? 'Perkiraan · batch belum dikunci' : 'Harga dibekukan',
                        $this->t($r)['tanpa_kelas'] => 'Kelas belum ditetapkan · klik untuk mengisi',
                        default => 'Harga edisi belum diisi: '.implode(', ', $this->t($r)['edisi_tanpa_harga']),
                    })
                    ->url(fn (Organisasi $r) => ! $this->t($r)['lengkap'] && $this->t($r)['tanpa_kelas'] && KelasHargaJemaatResource::canViewAny()
                        ? KelasHargaJemaatResource::urlBelumKlasis($this->t($r)['klasis_id'] ?? null) : null),
                TextColumn::make('invoice')->label('Invoice')
                    ->state(fn (Organisasi $r) => $this->t($r)['invoice'] ? array_values($this->t($r)['invoice']) : ['Belum ada'])->listWithLineBreaks()
                    ->fontFamily(fn (Organisasi $r) => $this->t($r)['invoice'] ? 'mono' : null)->color(fn (Organisasi $r) => $this->t($r)['invoice'] ? null : 'gray')->size('sm')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('sisa')->label('Sisa tagihan')->alignEnd()
                    ->state(fn (Organisasi $r) => $this->t($r)['diinvoice'] ? $rp($this->t($r)['diinvoice'] - $this->t($r)['dibayar']) : '–')
                    ->color(fn (Organisasi $r) => ! $this->t($r)['diinvoice'] ? 'gray' : ($this->t($r)['diinvoice'] - $this->t($r)['dibayar'] > 0 ? 'danger' : 'success'))
                    ->description(fn (Organisasi $r) => $this->t($r)['diinvoice'] ? (count($this->t($r)['invoice']).' invoice · '.($this->t($r)['diinvoice'] - $this->t($r)['dibayar'] > 0 ? 'dibayar '.$rp($this->t($r)['dibayar']) : 'lunas')) : 'Belum diinvoice'),
            ])
            ->filters([
                SelectFilter::make('klasis')->label('Klasis')->searchable()
                    ->options(fn () => collect($this->data())->filter(fn ($t) => $t['klasis_uid'])->mapWithKeys(fn ($t) => [$t['klasis_uid'] => $t['klasis']])->sort()->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereIn('uid', collect($this->data())->where('klasis_uid', $data['value'])->keys()) : $query),
                SelectFilter::make('status')->label('Status')->options([
                    'siap' => 'Siap dibuatkan invoice', 'perkiraan' => 'Batch belum dikunci', 'tanpa_kelas' => 'Kelas belum ditetapkan', 'tanpa_harga' => 'Harga edisi kosong',
                    'belum_lunas' => 'Invoice belum lunas', 'lunas' => 'Lunas',
                ])->query(function (Builder $query, array $data) {
                    $f = match ($data['value'] ?? null) {
                        'siap' => fn ($t) => $t['siap_invoice'],
                        'perkiraan' => fn ($t) => $t['perkiraan'] && $t['lengkap'],
                        'tanpa_kelas' => fn ($t) => $t['tanpa_kelas'],
                        'tanpa_harga' => fn ($t) => $t['edisi_tanpa_harga'] !== [],
                        'belum_lunas' => fn ($t) => $t['diinvoice'] > $t['dibayar'],
                        'lunas' => fn ($t) => $t['semua_diinvoice'] && $t['diinvoice'] > 0 && $t['dibayar'] >= $t['diinvoice'],
                        default => null,
                    };

                    return $f ? $query->whereIn('uid', collect($this->data())->filter($f)->keys()) : $query;
                }),
            ])
            ->recordActions([
                Action::make('rincian')->label('Rincian')->iconButton()->tooltip('Rincian tagihan')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalHeading(fn (Organisasi $r) => 'Tagihan '.$r->nama.' · '.$this->tahun)
                    ->modalContent(fn (Organisasi $r) => view('filament.terbitan.rincian-tagihan', ['t' => $this->t($r)]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                Action::make('terbitkan')->label('Terbitkan')->icon(Heroicon::OutlinedDocumentPlus)->button()->size('sm')
                    ->visible(fn (Organisasi $r) => $this->t($r)['siap_invoice'])
                    ->authorize(fn () => auth()->user()->can('invoice_terbitan.buat'))
                    ->modalHeading(fn (Organisasi $r) => 'Terbitkan invoice · '.$r->nama)
                    ->modalDescription('Periksa jumlah yang harus dibayar. Hanya pesanan dari batch yang sudah dikunci dan belum ditagih yang masuk invoice.')
                    ->modalContent(fn (Organisasi $r) => view('filament.terbitan.rincian-tagihan', ['t' => $this->t($r), 'hanyaSiap' => true]))
                    ->schema(fn (Organisasi $r) => collect($this->t($r)['baris'])->where('dikunci', true)->where('diinvoice', false)->count() > 1
                        ? [Toggle::make('gabung')->label('Gabungkan semua edisi dalam satu invoice')->default(true)] : [])
                    ->modalSubmitActionLabel('Terbitkan')
                    ->action(function (Organisasi $record, array $data) {
                        $t = $this->t($record);
                        $edisi = collect($t['baris'])->where('dikunci', true)->where('diinvoice', false)->pluck('edisi_id')->all();
                        try {
                            $hasil = app(InvoiceTerbitanService::class)->terbitkan($t['klasis_uid'], $edisi, (bool) ($data['gabung'] ?? true), auth()->id() ? (string) auth()->id() : null, $record->uid);
                            Notification::make()->success()->title(count($hasil).' invoice diterbitkan untuk '.$record->nama)
                                ->body(collect($hasil)->pluck('nomor')->implode(', '))
                                ->actions([Action::make('cetak')->label('Cetak A5')->button()->url(route('invoice-terbitan.a5-jemaat', ['tahun' => $this->tahun, 'organisasi' => $record->uid]), shouldOpenInNewTab: true)])
                                ->persistent()->send();
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
                        }
                    }),
                ActionGroup::make([
                    Action::make('a5')->label('Invoice A5')->url(fn (Organisasi $r) => route('invoice-terbitan.a5-jemaat', ['tahun' => $this->tahun, 'organisasi' => $r->uid]), shouldOpenInNewTab: true),
                    Action::make('dot')->label('Dot matrix')->url(fn (Organisasi $r) => route('invoice-terbitan.dot-jemaat', ['tahun' => $this->tahun, 'organisasi' => $r->uid]), shouldOpenInNewTab: true),
                ])->label('Cetak')->tooltip('Cetak invoice')->icon(Heroicon::OutlinedPrinter)->iconButton()->color('gray')
                    ->visible(fn (Organisasi $r) => (bool) $this->t($r)['invoice']),
            ])
            ->emptyStateHeading('Belum ada pesanan '.$this->tahun);
    }
}
