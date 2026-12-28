<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Filament\Resources\Terbitan\AlamatPengirimanResource as R;
use App\Models\Organisasi;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListAlamatPengiriman extends ListRecords
{
    protected static string $resource = R::class;

    public function getSubheading(): ?string
    {
        return null;
    }

    protected ?array $hitungan = null;

    /**
     * Hitungan per status, mengikuti saringan (wilayah, klasis, aktif, memesan) tetapi tidak mengikuti tab.
     *
     * @return array{total: int, lengkap: int, nama: int, kosong: int, induk: int, lingkup: ?string}
     */
    public function hitung(): array
    {
        if ($this->hitungan !== null) {
            return $this->hitungan;
        }
        $q = R::getEloquentQuery()->withoutEagerLoads();
        foreach ($this->getTable()->getFilters() as $nama => $filter) {
            $filter->apply($q, $this->tableFilters[$nama] ?? []);
        }
        $h = ['total' => (clone $q)->count()];
        foreach ([R::LENGKAP, R::NAMA, R::KOSONG, R::INDUK] as $s) {
            $h[$s] = R::denganStatus(clone $q, $s)->count();
        }
        $id = $this->tableFilters['klasis']['value'] ?? null ?: ($this->tableFilters['wilayah']['value'] ?? null);
        $h['lingkup'] = $id ? Organisasi::whereKey($id)->value('nama') : null;

        return $this->hitungan = $h;
    }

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

    /** Setelah menyimpan alamat, angka di ringkasan dan tab dihitung ulang. */
    protected function afterActionCalled(Action $action): void
    {
        $this->hitungan = null;
        unset($this->cachedTabs);
    }

    public function getTabs(): array
    {
        $h = fn (string ...$k) => fn () => array_sum(array_map(fn ($x) => $this->hitung()[$x], $k));

        return [
            'semua' => Tab::make('Semua')->badge($h('total')),
            'perlu' => Tab::make('Perlu dilengkapi')->badge($h(R::NAMA, R::KOSONG))->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => R::denganStatus($query, 'perlu')),
            'lengkap' => Tab::make('Lengkap')->badge($h(R::LENGKAP))->modifyQueryUsing(fn (Builder $query) => R::denganStatus($query, R::LENGKAP)),
            'induk' => Tab::make('Lewat Jemaat induk')->badge($h(R::INDUK))->modifyQueryUsing(fn (Builder $query) => R::denganStatus($query, R::INDUK)),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.terbitan.alamat-ringkasan')->viewData(fn () => ['h' => $this->hitung()]),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }
}
