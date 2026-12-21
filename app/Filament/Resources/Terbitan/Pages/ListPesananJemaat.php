<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Domain\Publication\Services\RingkasanPesananService;
use App\Domain\Publication\Services\UbahPesananService;
use App\Enums\PublicationOrderBatchStatus as St;
use App\Filament\Resources\Terbitan\PesananJemaatResource;
use App\Models\Organisasi;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/** Ringkasan per tahun → terbitan → edisi, lalu daftar pesanan edisi yang dipilih. */
class ListPesananJemaat extends ListRecords
{
    protected static string $resource = PesananJemaatResource::class;

    #[Url]
    public ?int $tahun = null;

    #[Url]
    public ?string $edisi = null;

    public function mount(): void
    {
        parent::mount();
        $layanan = app(RingkasanPesananService::class);
        if (! in_array($this->tahun, $layanan->daftarTahun(), true)) {
            $this->tahun = $layanan->tahunBawaan();
        }
        $this->pastikanEdisi();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Pesanan Jemaat';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function pilihTahun(int $tahun): void
    {
        $this->tahun = $tahun;
        $this->edisi = null;
        $this->pastikanEdisi();
        $this->resetPage();
    }

    public function pilihEdisi(string $id): void
    {
        if (PublicationEdition::whereKey($id)->where('year', $this->tahun)->exists()) {
            $this->edisi = $id;
            $this->resetPage();
        }
    }

    /** Edisi terpilih harus milik tahun ini; bawaannya edisi dengan pesanan terbanyak. */
    private function pastikanEdisi(): void
    {
        if ($this->edisi && PublicationEdition::whereKey($this->edisi)->where('year', $this->tahun)->exists()) {
            return;
        }
        $this->edisi = PublicationEdition::where('year', $this->tahun)
            ->withCount('orders')->orderByDesc('orders_count')->orderBy('code')->value('id');
    }

    public function table(Table $table): Table
    {
        return PesananJemaatResource::table($table)
            ->modifyQueryUsing(fn ($query) => $query->where('publication_edition_id', $this->edisi ?? '-'))
            ->headerActions([$this->tambahAction()])
            ->recordActions([
                Action::make('ubah')->label('Ubah jumlah')->icon(Heroicon::OutlinedPencilSquare)->iconButton()->tooltip('Ubah atas permintaan customer')
                    ->authorize(fn () => static::bolehUbah())
                    ->modalHeading(fn (PublicationEditionOrder $r) => 'Ubah pesanan · '.($r->organisasi?->nama ?? ''))
                    ->modalDescription(fn (PublicationEditionOrder $r) => $this->keteranganKeadaan($r->edition, $r->organization_id))
                    ->modalSubmitActionLabel('Simpan perubahan')
                    ->fillForm(fn (PublicationEditionOrder $r) => ['jumlah' => $r->quantity])
                    ->schema([
                        TextInput::make('jumlah')->label('Jumlah baru (eksemplar)')->integer()->required()->minValue(0)->maxValue(100000)
                            ->helperText('Isi 0 bila customer membatalkan pesanan edisi ini.'),
                        static::isianAlasan(),
                    ])
                    ->action(fn (PublicationEditionOrder $record, array $data) => $this->simpan($record->edition, $record->organization_id, (int) $data['jumlah'], $data['alasan'])),
                Action::make('riwayat')->label('Riwayat')->icon(Heroicon::OutlinedClock)->iconButton()->color('gray')->tooltip('Riwayat perubahan')
                    ->modalHeading(fn (PublicationEditionOrder $r) => 'Riwayat pesanan · '.($r->organisasi?->nama ?? '').' · '.$r->edition?->code)
                    ->modalContent(fn (PublicationEditionOrder $r) => view('filament.terbitan.riwayat-pesanan', [
                        'riwayat' => app(UbahPesananService::class)->riwayat($r),
                        'pengguna' => User::whereIn('id', app(UbahPesananService::class)->riwayat($r)->pluck('changed_by')->filter())->pluck('name', 'id'),
                    ]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
            ]);
    }

    public static function bolehUbah(): bool
    {
        return (bool) auth()->user()?->can('terbitan_pesanan.ubah');
    }

    private static function isianAlasan(): Textarea
    {
        return Textarea::make('alasan')->label('Alasan / isi permintaan customer')->required()->maxLength(255)->rows(2)
            ->placeholder('Contoh: Permintaan Majelis lewat WA 21 Des, tambah 5 untuk anggota baru');
    }

    /** Pesanan baru untuk jemaat yang belum memesan edisi ini. */
    public function tambahAction(): Action
    {
        return Action::make('tambah')->label('Tambah pesanan')->icon(Heroicon::OutlinedPlus)
            ->authorize(fn () => static::bolehUbah())
            ->visible(fn () => filled($this->edisi))
            ->modalHeading(fn () => 'Tambah pesanan '.PublicationEdition::find($this->edisi)?->code)
            ->modalDescription('Untuk jemaat yang belum memesan edisi ini. Bila batch klasisnya sudah dikunci, harga langsung dibekukan dengan kelas harga jemaat saat ini.')
            ->schema([
                Select::make('organisasi')->label('Jemaat / C.K. / T.K.')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Organisasi::whereIn('jenis', Organisasi::JENIS_PEMESAN)->where('aktif', true)
                        ->where('nama', 'like', '%'.$search.'%')
                        ->whereNotIn('uid', PublicationEditionOrder::where('publication_edition_id', $this->edisi)->where('quantity', '>', 0)->select('organization_id'))
                        ->with('induk.induk')->orderBy('nama')->limit(30)->get()
                        ->mapWithKeys(fn (Organisasi $o) => [$o->uid => $o->nama.' · '.($o->klasis()?->nama ?? 'tanpa klasis')])->all())
                    ->getOptionLabelUsing(fn ($value) => Organisasi::where('uid', $value)->value('nama')),
                TextInput::make('jumlah')->label('Jumlah (eksemplar)')->integer()->required()->minValue(1)->maxValue(100000),
                static::isianAlasan(),
            ])
            ->action(fn (array $data) => $this->simpan(PublicationEdition::findOrFail($this->edisi), $data['organisasi'], (int) $data['jumlah'], $data['alasan']));
    }

    private function keteranganKeadaan(?PublicationEdition $edisi, string $orgUid): string
    {
        if (! $edisi) {
            return '';
        }
        $k = app(UbahPesananService::class)->keadaan($edisi, $orgUid);
        $rp = fn (int $v) => 'Rp '.number_format($v, 0, ',', '.');
        $teks = "Sekarang {$k['jumlah']} eks. Batch klasis: {$k['status_batch']->label()}.";
        if ($k['status_batch'] === St::Locked && $k['harga'] !== null) {
            $teks .= ' Harga tetap '.$rp($k['harga']).' per eks.';
        }
        if ($k['tertagih'] > 0) {
            $teks .= " Sudah ditagih {$k['tertagih']} eks: penambahan ditagih dengan invoice susulan, pengurangan dengan nota kredit (diterbitkan Keuangan). Invoice lama tidak berubah.";
        }

        return $teks;
    }

    private function simpan(PublicationEdition $edisi, string $orgUid, int $jumlah, string $alasan): void
    {
        try {
            $h = app(UbahPesananService::class)->ubah($edisi, $orgUid, $jumlah, $alasan, auth()->id() ? (string) auth()->id() : null);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Pesanan tidak diubah')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }
        $nama = Organisasi::where('uid', $orgUid)->value('nama');
        $rp = fn (?int $v) => $v === null ? '' : ' (Rp '.number_format(abs($v), 0, ',', '.').')';
        $body = match ($h['dampak']) {
            'susulan' => "Sudah ditagih {$h['tertagih']} eks. Perlu invoice susulan +{$h['selisih_eks']} eks".$rp($h['selisih_rp']).'; Keuangan menerbitkannya dari menu Tagihan per jemaat.',
            'kredit' => "Sudah ditagih {$h['tertagih']} eks. Perlu nota kredit ".abs($h['selisih_eks']).' eks'.$rp($h['selisih_rp']).'; Keuangan menerbitkannya dari menu Tagihan per jemaat.',
            default => $h['status_batch'] === St::Locked ? 'Batch sudah dikunci: harga per eksemplar tetap, subtotal dihitung ulang.' : null,
        };
        Notification::make()->success()->title("{$nama}: {$h['lama']} → {$h['baru']} eks")->body($body)->persistent($h['dampak'] !== null)->send();
        $this->resetTable();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.terbitan.pesanan-ringkasan')->viewData(fn () => [
                'r' => app(RingkasanPesananService::class)->ringkasan((int) $this->tahun),
                'daftarTahun' => app(RingkasanPesananService::class)->daftarTahun(),
                'tahunAktif' => (int) $this->tahun,
                'edisiAktif' => $this->edisi,
                'urlMatriks' => MatriksPesananJemaat::getUrl(['tahun' => $this->tahun]),
            ]),
            EmbeddedTable::make(),
        ]);
    }
}
