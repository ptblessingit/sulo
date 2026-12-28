<?php

namespace App\Filament\Pages;

use App\Domain\Publication\Services\BatchKlasisService;
use App\Domain\Publication\Services\InvoiceTerbitanService;
use App\Domain\Publication\Services\RingkasanPesananService;
use App\Domain\Publication\Services\TagihanJemaatService;
use App\Enums\PublicationOrderBatchStatus as St;
use App\Http\Controllers\InvoiceTerbitanController;
use App\Models\InvoiceTerbitan;
use App\Models\InvoiceTerbitanBaris;
use App\Models\Organisasi;
use App\Models\Pengaturan;
use App\Models\PublicationCongregationPriceClass;
use App\Models\PublicationEdition;
use App\Models\PublicationOrderBatch;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Invoice terbitan PT SULO: verifikasi dan kunci batch klasis per edisi, lalu terbitkan invoice
 * per edisi atau gabungan, cetak A5/dot matrix, kirim lewat WhatsApp, dan catat pembayaran.
 */
class TagihanTerbitan extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.terbitan.invoice';

    protected static ?string $slug = 'invoice-terbitan';

    protected static ?string $title = 'Invoice Terbitan';

    protected static ?string $navigationLabel = 'Invoice terbitan';

    protected static string|UnitEnum|null $navigationGroup = 'Terbitan & Distribusi';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 60;

    #[Url]
    public ?int $tahun = null;

    #[Url]
    public ?string $edisi = null;

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return (bool) ($u?->can('invoice_terbitan.lihat') || $u?->can('terbitan_pesanan.verifikasi') || $u?->can('terbitan_pesanan.kunci'));
    }

    public function mount(): void
    {
        $r = app(RingkasanPesananService::class);
        if (! in_array($this->tahun, $r->daftarTahun(), true)) {
            $this->tahun = $r->tahunBawaan();
        }
        if (! $this->edisi || ! PublicationEdition::whereKey($this->edisi)->where('year', $this->tahun)->exists()) {
            $this->edisi = PublicationEdition::where('year', $this->tahun)->withCount('orders')->orderByDesc('orders_count')->orderBy('code')->value('id');
        }
    }

    public function pilihTahun(int $tahun): void
    {
        $this->tahun = $tahun;
        $this->edisi = null;
        $this->mount();
        $this->resetTable();
    }

    public function pilihEdisi(string $id): void
    {
        if (PublicationEdition::whereKey($id)->where('year', $this->tahun)->exists()) {
            $this->edisi = $id;
        }
    }

    private function oleh(): ?string
    {
        return auth()->id() ? (string) auth()->id() : null;
    }

    private function gagal(ValidationException $e): void
    {
        Notification::make()->danger()->title(collect($e->errors())->flatten()->first() ?? 'Gagal.')->send();
    }

    private function batch(array $arguments): PublicationOrderBatch
    {
        return PublicationOrderBatch::where('publication_edition_id', $this->edisi)->findOrFail($arguments['batch'] ?? '');
    }

    /** Data halaman: KPI tahun, edisi, dan baris batch klasis untuk edisi terpilih. */
    protected function getViewData(): array
    {
        $ringkasan = app(RingkasanPesananService::class)->ringkasan((int) $this->tahun);
        $r = InvoiceTerbitan::ringkasTahun((int) $this->tahun);
        $kpi = ['total' => $r['ditagih'], 'dibayar' => $r['dibayar'], 'jumlah' => $r['jumlah'], 'lunas' => $r['lunas'],
            'piutang' => $r['piutang'], 'belum_lunas' => $r['belum_lunas'], 'kredit' => $r['kredit']];

        $batch = [];
        $edisi = $this->edisi ? PublicationEdition::with('publication')->find($this->edisi) : null;
        if ($edisi) {
            $layanan = app(BatchKlasisService::class);
            $ditagih = collect(app(InvoiceTerbitanService::class)->tertagih(
                InvoiceTerbitanBaris::where('publication_edition_id', $edisi->id)->distinct()->pluck('publication_edition_order_id')));
            $semua = PublicationOrderBatch::where('publication_edition_id', $edisi->id)->get();
            $klasis = Organisasi::with('induk')->whereIn('uid', $semua->pluck('klasis_organization_id'))->get()->keyBy('uid');
            // Sekali baca untuk semua batch (sebelumnya satu kali per batch klasis).
            $perKlasis = $layanan->pesananPerKlasis($edisi->id);
            $berkelas = PublicationCongregationPriceClass::whereIn('organization_id', $perKlasis->flatten()->pluck('organization_id'))->pluck('organization_id')->flip();
            foreach ($semua as $b) {
                $pesanan = $perKlasis->get($b->klasis_organization_id, collect());
                $k = $klasis->get($b->klasis_organization_id);
                $batch[] = [
                    'id' => $b->id, 'klasis' => $k?->nama ?? 'Klasis tidak ditemukan', 'klasis_uid' => $b->klasis_organization_id, 'wilayah' => $k?->induk?->nama,
                    'urut' => [(int) ($k?->induk?->urutan ?? 9999), (int) ($k?->urutan ?? 9999), $k?->nama],
                    'status' => $b->status, 'penerima' => $pesanan->count(), 'eksemplar' => (int) $pesanan->sum('quantity'),
                    'ditagih' => $pesanan->filter(fn ($o) => ($ditagih[$o->id] ?? 0) >= $o->quantity)->count(),
                    'tanpa_kelas' => $b->status === St::Locked ? 0 : $pesanan->reject(fn ($o) => $berkelas->has($o->organization_id))->count(),
                ];
            }
            usort($batch, fn ($a, $b) => $a['urut'] <=> $b['urut']);
        }
        $n = fn ($s) => collect($batch)->where('status', $s)->count();

        return [
            'r' => $ringkasan, 'daftarTahun' => app(RingkasanPesananService::class)->daftarTahun(), 'tahunAktif' => (int) $this->tahun,
            'edisiAktif' => $edisi, 'kpi' => $kpi, 'batch' => $batch,
            'hitungBatch' => ['kunci' => $n(St::Locked), 'verifikasi' => $n(St::Verified), 'draft' => $n(St::Draft), 'total' => count($batch)],
            'hargaLengkap' => $edisi?->loadMissing('prices')->hargaLengkap() ?? false,
            'boleh' => ['verifikasi' => auth()->user()->can('terbitan_pesanan.verifikasi'), 'kunci' => auth()->user()->can('terbitan_pesanan.kunci'),
                'buka' => auth()->user()->can('terbitan_pesanan.buka_kunci'), 'invoice' => auth()->user()->can('invoice_terbitan.buat')],
        ];
    }

    public function verifikasiAction(): Action
    {
        return Action::make('verifikasi')->label('Verifikasi')->size('sm')->color('gray')
            ->authorize(fn () => auth()->user()->can('terbitan_pesanan.verifikasi'))
            ->action(function (array $arguments) {
                try {
                    app(BatchKlasisService::class)->verifikasi($this->batch($arguments), $this->oleh());
                    Notification::make()->success()->title('Batch diverifikasi')->send();
                } catch (ValidationException $e) {
                    $this->gagal($e);
                }
            });
    }

    public function kunciAction(): Action
    {
        return Action::make('kunci')->label('Kunci')->size('sm')
            ->authorize(fn () => auth()->user()->can('terbitan_pesanan.kunci'))
            ->requiresConfirmation()->modalHeading('Kunci batch klasis?')
            ->modalDescription('Kelas dan harga setiap jemaat dibekukan ke pesanan. Setelah dikunci, pesanan klasis ini tidak bisa diubah lewat input massal atau formulir publik sampai dibuka kembali.')
            ->action(function (array $arguments) {
                try {
                    app(BatchKlasisService::class)->kunci($this->batch($arguments), $this->oleh());
                    Notification::make()->success()->title('Batch dikunci; harga dibekukan')->send();
                } catch (ValidationException $e) {
                    $this->gagal($e);
                }
            });
    }

    public function bukaKunciAction(): Action
    {
        return Action::make('bukaKunci')->label('Buka')->size('sm')->color('gray')
            ->authorize(fn () => auth()->user()->can('terbitan_pesanan.buka_kunci'))
            ->modalHeading('Buka kembali ke Draft')
            ->schema([TextInput::make('alasan')->label('Alasan')->required()->maxLength(255)])
            ->action(function (array $arguments, array $data) {
                try {
                    app(BatchKlasisService::class)->bukaKembali($this->batch($arguments), $this->oleh(), $data['alasan']);
                    Notification::make()->success()->title('Batch kembali ke Draft')->send();
                } catch (ValidationException $e) {
                    $this->gagal($e);
                }
            });
    }

    public function invoiceEdisiAction(): Action
    {
        return Action::make('invoiceEdisi')->label('Buat invoice')->size('sm')
            ->authorize(fn () => auth()->user()->can('invoice_terbitan.buat'))
            ->requiresConfirmation()->modalHeading('Terbitkan invoice per edisi?')
            ->modalDescription(function (array $arguments) {
                $b = $this->batch($arguments);
                $t = collect(app(TagihanJemaatService::class)->semua((int) $this->tahun))->where('klasis_uid', $b->klasis_organization_id)
                    ->flatMap(fn ($j) => collect($j['baris'])->where('edisi_id', $b->publication_edition_id)->where('dikunci', true)->where('diinvoice', false));

                return 'Satu invoice untuk setiap Jemaat/C.K./T.K. di klasis ini yang belum ditagih: '.$t->count().' invoice, total Rp '
                    .number_format((int) $t->sum('subtotal'), 0, ',', '.').'. Rincian per jemaat ada di menu Tagihan per jemaat.';
            })
            ->action(function (array $arguments) {
                try {
                    $b = $this->batch($arguments);
                    $hasil = app(InvoiceTerbitanService::class)->terbitkan($b->klasis_organization_id, [$b->publication_edition_id], false, $this->oleh());
                    Notification::make()->success()->title(count($hasil).' invoice diterbitkan')->send();
                    $this->tableFilters['klasis']['value'] = $b->klasis_organization_id;
                    $this->resetTable();
                } catch (ValidationException $e) {
                    $this->gagal($e);
                }
            });
    }

    /** Invoice gabungan: beberapa edisi untuk satu tempat pelayanan dalam satu invoice. */
    public function gabunganAction(): Action
    {
        $edisi = fn () => PublicationEdition::where('year', $this->tahun)->orderBy('code')->pluck('code', 'id')->all();

        return Action::make('gabungan')->label('Invoice gabungan')->icon(Heroicon::OutlinedSquare2Stack)
            ->authorize(fn () => auth()->user()->can('invoice_terbitan.buat'))
            ->modalHeading('Invoice gabungan')
            ->modalDescription('Satu invoice per Jemaat/C.K./T.K. berisi semua edisi yang dipilih. Hanya pesanan dari batch klasis yang sudah dikunci dan belum ditagih.')
            ->schema([
                Select::make('klasis')->label('Klasis')->required()->searchable()
                    ->options(fn () => Organisasi::whereIn('uid', PublicationOrderBatch::whereIn('publication_edition_id', array_keys($edisi()))
                        ->where('status', St::Locked->value)->select('klasis_organization_id'))->orderBy('nama')->pluck('nama', 'uid')->all())
                    ->helperText('Hanya klasis yang punya batch terkunci.'),
                CheckboxList::make('edisi')->label('Edisi')->required()->options($edisi)->default(fn () => array_keys($edisi()))->columns(2),
            ])
            ->action(function (array $data) {
                try {
                    $hasil = app(InvoiceTerbitanService::class)->terbitkan($data['klasis'], $data['edisi'], true, $this->oleh());
                    Notification::make()->success()->title(count($hasil).' invoice gabungan diterbitkan')->send();
                    $this->tableFilters['klasis']['value'] = $data['klasis'];
                    $this->resetTable();
                } catch (ValidationException $e) {
                    $this->gagal($e);
                }
            });
    }

    protected function getHeaderActions(): array
    {
        return [$this->gabunganAction()];
    }

    public function table(Table $table): Table
    {
        $rp = fn ($state) => 'Rp '.number_format((int) $state, 0, ',', '.');

        return $table
            ->query(fn () => InvoiceTerbitan::query()->with(['baris', 'asal'])->where('tahun', $this->tahun))
            ->heading('Invoice '.$this->tahun)
            ->defaultSort('nomor', 'desc')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->searchable()->sortable()->fontFamily('mono')->weight('semibold')
                    ->description(fn (InvoiceTerbitan $r) => match (true) {
                        $r->kredit() => 'Nota kredit · mengurangi '.$r->asal?->nomor,
                        $r->susulan() => 'Invoice susulan',
                        default => null,
                    }),
                TextColumn::make('penerima_nama')->label('Penerima')->searchable()->sortable()
                    ->description(fn (InvoiceTerbitan $r) => $r->klasis_nama.($r->kelas_harga ? ' · Kelas '.($r->kelas_harga === 'CITY' ? 'Kota' : 'Desa') : '')),
                TextColumn::make('edisi')->label('Edisi')->state(fn (InvoiceTerbitan $r) => $r->baris->pluck('kode_edisi')->all())->badge()->color('gray'),
                TextColumn::make('total')->label('Total')->alignEnd()->sortable()
                    ->formatStateUsing(fn ($state, InvoiceTerbitan $record) => ($record->kredit() ? '− ' : '').$rp($state))
                    ->color(fn (InvoiceTerbitan $r) => $r->kredit() ? 'warning' : null)
                    ->description(fn (InvoiceTerbitan $r) => $r->dikreditkan > 0 ? 'Bersih '.$rp($r->tagihanBersih()) : null),
                TextColumn::make('bayar')->label('Status')->state(fn (InvoiceTerbitan $r) => $r->statusBayar())->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Lunas' => 'success', 'Dibayar sebagian', 'Lebih bayar' => 'warning', 'Dibatalkan', 'Nota kredit', 'Dikreditkan penuh' => 'gray', default => 'danger'
                    })
                    ->description(fn (InvoiceTerbitan $r) => match (true) {
                        $r->lebihBayar() > 0 => 'Lebih '.$rp($r->lebihBayar()),
                        $r->dibayar > 0 && ! $r->batal() && $r->sisa() > 0 => 'Sisa '.$rp($r->sisa()),
                        default => null,
                    }),
                TextColumn::make('tanggal')->label('Tanggal')->date('d M Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('klasis')->label('Klasis')->attribute('klasis_organization_id')->searchable()
                    ->options(fn () => InvoiceTerbitan::where('tahun', $this->tahun)->orderBy('klasis_nama')->pluck('klasis_nama', 'klasis_organization_id')->all()),
                SelectFilter::make('status_bayar')->label('Status')->options(['belum' => 'Belum lunas', 'lunas' => 'Lunas', 'lebih' => 'Lebih bayar', 'kredit' => 'Nota kredit', 'batal' => 'Dibatalkan'])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'belum' => $query->belumLunas(),
                        'lunas' => $query->lunas(),
                        'lebih' => $query->tagihanAktif()->whereRaw('dibayar + dikreditkan > total'),
                        'kredit' => $query->where('status', InvoiceTerbitan::TERBIT)->where('jenis', InvoiceTerbitan::KREDIT),
                        'batal' => $query->where('status', InvoiceTerbitan::BATAL),
                        default => $query,
                    }),
            ])
            ->headerActions([
                Action::make('a5Klasis')->label('Cetak semua A5')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->visible(fn () => filled($this->tableFilters['klasis']['value'] ?? null))
                    ->url(fn () => route('invoice-terbitan.a5-klasis', ['tahun' => $this->tahun, 'klasis' => $this->tableFilters['klasis']['value']]), shouldOpenInNewTab: true),
                Action::make('dotKlasis')->label('Dot matrix')->color('gray')
                    ->visible(fn () => filled($this->tableFilters['klasis']['value'] ?? null))
                    ->url(fn () => route('invoice-terbitan.dot-klasis', ['tahun' => $this->tahun, 'klasis' => $this->tableFilters['klasis']['value']]), shouldOpenInNewTab: true),
                Action::make('rekap')->label('Rekap klasis (A4)')->color('gray')
                    ->visible(fn () => filled($this->tableFilters['klasis']['value'] ?? null))
                    ->url(fn () => route('invoice-terbitan.rekap', ['tahun' => $this->tahun, 'klasis' => $this->tableFilters['klasis']['value']]), shouldOpenInNewTab: true),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('a5')->label('Invoice A5')->icon(Heroicon::OutlinedPrinter)->color('gray')
                        ->url(fn (InvoiceTerbitan $r) => route('invoice-terbitan.a5', $r), shouldOpenInNewTab: true),
                    Action::make('dot')->label('Dot matrix')->color('gray')
                        ->url(fn (InvoiceTerbitan $r) => route('invoice-terbitan.dot', $r), shouldOpenInNewTab: true),
                ])->label('Cetak')->icon(Heroicon::OutlinedPrinter)->button()->color('gray')->size('sm'),
                Action::make('wa')->label('WhatsApp')->iconButton()->tooltip('Kirim lewat WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)->color('success')
                    ->visible(fn (InvoiceTerbitan $r) => ! $r->batal() && InvoiceTerbitanService::nomorWa($r->kontak_telepon) !== null && auth()->user()->can('invoice_terbitan.lihat'))
                    ->url(fn (InvoiceTerbitan $r) => 'https://wa.me/'.InvoiceTerbitanService::nomorWa($r->kontak_telepon).'?text='.rawurlencode(
                        ($r->kredit()
                            ? "Shalom, berikut nota kredit {$r->nomor} untuk {$r->penerima_nama} sebesar {$rp($r->total)} yang mengurangi invoice {$r->asal?->nomor}.\n"
                            : "Shalom, berikut invoice {$r->nomor} untuk {$r->penerima_nama} sebesar {$rp($r->sisa() ?: $r->tagihanBersih())}.\n")
                        .InvoiceTerbitanController::tautanPublik($r)."\nTerima kasih. - ".(Pengaturan::aktif()->nama_perusahaan ?: 'PT SULO')), shouldOpenInNewTab: true),
                Action::make('bayar')->label('Catat bayar')->icon(Heroicon::OutlinedBanknotes)
                    ->visible(fn (InvoiceTerbitan $r) => ! $r->batal() && $r->sisa() > 0)
                    ->authorize(fn () => auth()->user()->can('pembayaran_terbitan.catat'))
                    ->modalHeading(fn (InvoiceTerbitan $r) => 'Pembayaran '.$r->nomor)
                    ->modalDescription(fn (InvoiceTerbitan $r) => 'Sisa tagihan '.$rp($r->sisa()))
                    ->schema(fn (InvoiceTerbitan $r) => [
                        TextInput::make('jumlah')->label('Jumlah')->integer()->required()->minValue(1)->maxValue($r->sisa())->default($r->sisa())->prefix('Rp'),
                        DatePicker::make('tanggal')->label('Tanggal bayar')->required()->default(today())->maxDate(today()),
                        Select::make('metode')->label('Metode')->options(['TRANSFER' => 'Transfer bank', 'TUNAI' => 'Tunai'])->default('TRANSFER')->required(),
                        TextInput::make('referensi')->label('Referensi / no. transfer')->maxLength(120),
                        TextInput::make('catatan')->label('Catatan')->maxLength(255),
                    ])
                    ->action(function (InvoiceTerbitan $record, array $data) {
                        try {
                            app(InvoiceTerbitanService::class)->catatBayar($record, (int) $data['jumlah'], $data['tanggal'], $data['metode'], $data['referensi'] ?? null, $data['catatan'] ?? null, $this->oleh());
                            Notification::make()->success()->title('Pembayaran dicatat')->send();
                        } catch (ValidationException $e) {
                            $this->gagal($e);
                        }
                    }),
                Action::make('batal')->label('Batalkan')->iconButton()->tooltip(fn (InvoiceTerbitan $r) => $r->kredit() ? 'Batalkan nota kredit' : 'Batalkan invoice')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (InvoiceTerbitan $r) => ! $r->batal() && $r->dibayar === 0)
                    ->authorize(fn () => auth()->user()->can('invoice_terbitan.buat'))
                    ->modalHeading(fn (InvoiceTerbitan $r) => 'Batalkan '.$r->nomor.'?')
                    ->modalDescription(fn (InvoiceTerbitan $r) => $r->kredit()
                        ? 'Invoice '.$r->asal?->nomor.' kembali ditagih penuh dan pengurangannya muncul lagi sebagai "perlu nota kredit". Nomor ini tidak dipakai ulang.'
                        : 'Pesanannya bisa ditagih lagi dengan invoice baru. Nomor ini tidak dipakai ulang.')
                    ->schema([TextInput::make('alasan')->label('Alasan')->required()->maxLength(255)])
                    ->action(function (InvoiceTerbitan $record, array $data) {
                        try {
                            app(InvoiceTerbitanService::class)->batalkan($record, $data['alasan'], $this->oleh());
                            Notification::make()->success()->title('Invoice dibatalkan')->send();
                        } catch (ValidationException $e) {
                            $this->gagal($e);
                        }
                    }),
            ])
            ->emptyStateHeading('Belum ada invoice '.$this->tahun)
            ->emptyStateDescription('Kunci batch klasis di atas, lalu klik Buat invoice atau Invoice gabungan.');
    }
}
