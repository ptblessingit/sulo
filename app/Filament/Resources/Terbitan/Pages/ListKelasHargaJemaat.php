<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Domain\Publication\Exceptions\PriceClassLockedException;
use App\Domain\Publication\Services\CongregationPriceClassAssignmentService;
use App\Enums\PublicationPriceClass;
use App\Filament\Resources\Terbitan\KelasHargaJemaatResource;
use App\Models\Organisasi;
use App\Models\PublicationCongregationPriceClass;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListKelasHargaJemaat extends ListRecords
{
    protected static string $resource = KelasHargaJemaatResource::class;

    public function getSubheading(): ?string
    {
        return null;
    }

    /**
     * Hitungan untuk ringkasan dan tab, mengikuti saringan yang sedang aktif
     * (wilayah, klasis, aktif, memesan) tetapi tidak mengikuti tab.
     *
     * @return array{total: int, kota: int, desa: int, belum: int, terkunci: int, tanpa_alamat: int, lingkup: ?string}
     */
    public function hitung(): array
    {
        return $this->hitungan ??= $this->hitungUlang();
    }

    /** Disimpan selama satu permintaan; dikosongkan saat saringan atau kelas berubah. */
    protected ?array $hitungan = null;

    /** @return array{total: int, kota: int, desa: int, belum: int, terkunci: int, tanpa_alamat: int, lingkup: ?string} */
    protected function hitungUlang(): array
    {
        $q = KelasHargaJemaatResource::getEloquentQuery()->withoutEagerLoads();
        foreach ($this->getTable()->getFilters() as $nama => $filter) {
            $filter->apply($q, $this->tableFilters[$nama] ?? []);
        }
        $total = (clone $q)->count();
        $kelas = PublicationCongregationPriceClass::query()
            ->whereIn('organization_id', (clone $q)->select('uid'))
            ->selectRaw('price_class, count(*) as n')->groupBy('price_class')->pluck('n', 'price_class');
        $kota = (int) ($kelas[PublicationPriceClass::City->value] ?? 0);
        $desa = (int) ($kelas[PublicationPriceClass::Village->value] ?? 0);
        $terkunci = PublicationCongregationPriceClass::whereIn('organization_id', (clone $q)->select('uid'))->whereNotNull('locked_at')->count();
        $tanpaAlamat = (clone $q)->whereDoesntHave('alamat', fn ($a) => $a->whereNotNull('alamat')->where('alamat', '<>', ''))->count();

        $id = $this->tableFilters['klasis']['value'] ?? null ?: ($this->tableFilters['wilayah']['value'] ?? null);
        $lingkup = $id ? Organisasi::whereKey($id)->value('nama') : null;

        return ['total' => $total, 'kota' => $kota, 'desa' => $desa, 'belum' => max(0, $total - $kota - $desa), 'terkunci' => $terkunci, 'tanpa_alamat' => $tanpaAlamat, 'lingkup' => $lingkup];
    }

    /** Ganti wilayah: kosongkan klasis yang bukan bagian wilayah itu; hitungan tab ikut saringan. */
    public function updatedTableFilters(): void
    {
        $wilayah = $this->tableFilters['wilayah']['value'] ?? null;
        $klasis = $this->tableFilters['klasis']['value'] ?? null;
        if ($wilayah && $klasis && ! Organisasi::whereKey($klasis)->where('induk_id', $wilayah)->exists()) {
            $this->tableFilters['klasis']['value'] = null;
        }
        $this->hitungan = null;
        unset($this->cachedTabs);
    }

    public function getTabs(): array
    {
        // Angka dihitung saat tampil (tabel dan saringannya sudah siap), bukan saat mount.
        $h = fn (string $k) => fn () => $this->hitung()[$k];

        return [
            'semua' => Tab::make('Semua')->badge($h('total')),
            'belum' => Tab::make('Belum')->badge($h('belum'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereDoesntHave('kelasHarga')),
            'kota' => Tab::make('Kota')->badge($h('kota'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('kelasHarga', fn ($k) => $k->where('price_class', PublicationPriceClass::City))),
            'desa' => Tab::make('Desa')->badge($h('desa'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('kelasHarga', fn ($k) => $k->where('price_class', PublicationPriceClass::Village))),
        ];
    }

    /** Tombol Kota/Desa di baris. Klik kelas yang sudah aktif untuk mengosongkannya. */
    public function setKelas(string $uid, string $kelas): void
    {
        abort_unless(KelasHargaJemaatResource::bolehKelola(), 403);
        $o = Organisasi::where('uid', $uid)->whereIn('jenis', Organisasi::JENIS_PEMESAN)->firstOrFail();
        $pilih = PublicationPriceClass::from($kelas);
        $layanan = app(CongregationPriceClassAssignmentService::class);

        try {
            if ($o->kelasHarga?->price_class === $pilih) {
                $layanan->clear($o->uid);
                Notification::make()->title("{$o->nama}: kelas harga dikosongkan")->send();
            } else {
                $layanan->assign($o->uid, $pilih, ['source' => 'manual']);
                Notification::make()->success()->title("{$o->nama}: {$pilih->label()}")->send();
            }
        } catch (PriceClassLockedException $e) {
            Notification::make()->warning()->title('Kelas harga terkunci')->body($e->getMessage())->send();

            return;
        }
        $this->hitungan = null;
        unset($this->cachedTabs); // hitungan di tab dihitung ulang; saringan tetap
    }

    protected function getHeaderActions(): array
    {
        return [
            // Muncul setelah satu klasis dipilih di saringan.
            Action::make('kunci_klasis')
                ->label(fn () => 'Kunci klasifikasi '.($this->klasisTerpilih()?->nama ?? 'klasis'))
                ->icon(Heroicon::OutlinedLockClosed)
                ->visible(fn () => KelasHargaJemaatResource::bolehKelola() && $this->klasisTerpilih())
                ->requiresConfirmation()
                ->modalHeading(fn () => 'Kunci klasifikasi '.$this->klasisTerpilih()?->nama.'?')
                ->modalDescription(function () {
                    $h = $this->hitungKlasis();
                    $baru = $h['berkelas'] - $h['sudah'];
                    $teks = $baru
                        ? "{$baru} kelas harga akan dikunci".($h['sudah'] ? " ({$h['sudah']} lainnya sudah terkunci)" : '').'. Tombol Kota/Desa-nya tidak bisa diklik lagi; membuka kunci hanya oleh Admin atau Keuangan, dengan alasan.'
                        : "Semua {$h['sudah']} kelas harga yang sudah ditetapkan di klasis ini sudah terkunci.";

                    return $h['belum'] ? $teks." Perhatian: {$h['belum']} dari {$h['total']} belum diklasifikasi dan belum bisa dikunci." : $teks;
                })
                ->modalSubmitActionLabel('Kunci')
                ->action(function () {
                    $h = app(CongregationPriceClassAssignmentService::class)->kunci($this->uidKlasis());
                    $this->hitungan = null;
                    unset($this->cachedTabs);
                    Notification::make()->success()->title("{$this->klasisTerpilih()->nama}: {$h['dikunci']} kelas harga dikunci")
                        ->body(KelasHargaJemaatResource::rincianKunci($h))->send();
                }),
        ];
    }

    private function klasisTerpilih(): ?Organisasi
    {
        $id = $this->tableFilters['klasis']['value'] ?? null;

        return $id ? Organisasi::where('jenis', Organisasi::JENIS_KLASIS)->find($id) : null;
    }

    /** UID semua Jemaat/C.K./T.K. aktif di klasis terpilih, tanpa melihat saringan lain. */
    private function uidKlasis(): array
    {
        $klasis = $this->klasisTerpilih();
        if (! $klasis) {
            return [];
        }
        $q = KelasHargaJemaatResource::getEloquentQuery()->withoutEagerLoads()->where('aktif', true);
        $this->getTable()->getFilter('klasis')->apply($q, ['value' => $klasis->id]);

        return $q->pluck('uid')->all();
    }

    /** @return array{total: int, berkelas: int, sudah: int, belum: int} */
    private function hitungKlasis(): array
    {
        $uid = $this->uidKlasis();
        $kelas = PublicationCongregationPriceClass::whereIn('organization_id', $uid);
        $berkelas = (clone $kelas)->count();

        return ['total' => count($uid), 'berkelas' => $berkelas, 'sudah' => $kelas->whereNotNull('locked_at')->count(), 'belum' => count($uid) - $berkelas];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.terbitan.kelas-harga-ringkasan')->viewData(fn () => ['h' => $this->hitung()]),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }
}
