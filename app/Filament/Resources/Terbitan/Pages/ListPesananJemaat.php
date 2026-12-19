<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Filament\Resources\Terbitan\PesananJemaatResource;
use App\Models\PublicationEditionOrder;
use Filament\Resources\Pages\ListRecords;

class ListPesananJemaat extends ListRecords
{
    protected static string $resource = PesananJemaatResource::class;

    public function getSubheading(): ?string
    {
        $per = PublicationEditionOrder::query()->join('publication_editions as e', 'e.id', '=', 'publication_edition_orders.publication_edition_id')
            ->selectRaw('e.code as kode, count(*) as n, sum(quantity) as q')->groupBy('e.code')->orderBy('e.code')->get();

        return $per->isEmpty() ? 'Belum ada pesanan.' : $per->map(fn ($r) => "{$r->kode}: {$r->n} pemesan, ".number_format((int) $r->q, 0, ',', '.').' eksemplar')->implode(' · ');
    }
}
