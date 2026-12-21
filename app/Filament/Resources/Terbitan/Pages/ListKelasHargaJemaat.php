<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Domain\Publication\Services\CongregationPriceClassAssignmentService;
use App\Enums\PublicationPriceClass;
use App\Filament\Resources\Terbitan\KelasHargaJemaatResource;
use App\Models\Organisasi;
use App\Models\PublicationCongregationPriceClass;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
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
     * @return array{total: int, kota: int, desa: int, belum: int, lingkup: ?string}
     */
    public function hitung(): array
    {
        return $this->hitungan ??= $this->hitungUlang();
    }

    /** Disimpan selama satu permintaan; dikosongkan saat saringan atau kelas berubah. */
    protected ?array $hitungan = null;

    /** @return array{total: int, kota: int, desa: int, belum: int, lingkup: ?string} */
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

        $id = $this->tableFilters['klasis']['value'] ?? null ?: ($this->tableFilters['wilayah']['value'] ?? null);
        $lingkup = $id ? Organisasi::whereKey($id)->value('nama') : null;

        return ['total' => $total, 'kota' => $kota, 'desa' => $desa, 'belum' => max(0, $total - $kota - $desa), 'lingkup' => $lingkup];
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

        if ($o->kelasHarga?->price_class === $pilih) {
            $layanan->clear($o->uid);
            Notification::make()->title("{$o->nama}: kelas harga dikosongkan")->send();
        } else {
            $layanan->assign($o->uid, $pilih, ['source' => 'manual']);
            Notification::make()->success()->title("{$o->nama}: {$pilih->label()}")->send();
        }
        $this->hitungan = null;
        unset($this->cachedTabs); // hitungan di tab dihitung ulang; saringan tetap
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
