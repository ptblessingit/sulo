<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Domain\Publication\Services\RingkasanPesananService;
use App\Filament\Resources\Terbitan\PesananJemaatResource;
use App\Models\PublicationEdition;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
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
            ->modifyQueryUsing(fn ($query) => $query->where('publication_edition_id', $this->edisi ?? '-'));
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
