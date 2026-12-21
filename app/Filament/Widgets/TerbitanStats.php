<?php

namespace App\Filament\Widgets;

use App\Domain\Publication\Services\RingkasanPesananService;
use App\Enums\PublicationOrderBatchStatus;
use App\Filament\Pages\TagihanTerbitan;
use App\Filament\Resources\Terbitan\PesananJemaatResource;
use App\Models\InvoiceTerbitan;
use App\Models\PublicationOrderBatch;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Ringkasan Terbitan & Distribusi di dasbor: pesanan per terbitan tahun berjalan, batch, dan piutang. */
class TerbitanStats extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('terbitan.lihat');
    }

    protected function getHeading(): ?string
    {
        return 'Terbitan '.app(RingkasanPesananService::class)->tahunBawaan();
    }

    protected function getStats(): array
    {
        $layanan = app(RingkasanPesananService::class);
        $tahun = $layanan->tahunBawaan();
        $r = $layanan->ringkasan($tahun);
        $n = fn ($v) => number_format((int) $v, 0, ',', '.');
        $url = PesananJemaatResource::getUrl('index', ['tahun' => $tahun]);

        $stats = [];
        foreach ($r['terbitan'] as $t) {
            $dibuka = $t['dibuka'] ? 'Dibuka: '.$t['dibuka']['kode'] : 'Pemesanan ditutup';
            $stats[] = Stat::make($t['nama'], $n($t['eksemplar']).' eks')
                ->description($n($t['pemesan']).' pemesan · '.$dibuka)->color($t['dibuka'] ? 'success' : 'gray')->url($url);
        }

        $edisi = collect($r['terbitan'])->flatMap(fn ($t) => $t['slot'])->where('ada', true)->pluck('id');
        $batch = PublicationOrderBatch::whereIn('publication_edition_id', $edisi);
        $kunci = (clone $batch)->where('status', PublicationOrderBatchStatus::Locked->value)->count();
        $stats[] = Stat::make('Batch klasis dikunci', $kunci.' dari '.(clone $batch)->count())
            ->description($r['tempat'] ? $n($r['tempat']).' tempat pelayanan di '.$n($r['klasis']).' klasis' : 'Belum ada pesanan')
            ->url(TagihanTerbitan::canAccess() ? TagihanTerbitan::getUrl() : null);

        if (auth()->user()->can('invoice_terbitan.lihat')) {
            $inv = InvoiceTerbitan::where('tahun', $tahun)->where('status', InvoiceTerbitan::TERBIT);
            $piutang = (int) (clone $inv)->sum('total') - (int) (clone $inv)->sum('dibayar');
            $stats[] = Stat::make('Piutang invoice', 'Rp '.$n($piutang))
                ->description($n((clone $inv)->whereColumn('dibayar', '<', 'total')->count()).' invoice belum lunas')
                ->color($piutang > 0 ? 'danger' : 'success')->url(TagihanTerbitan::getUrl());
        }

        return $stats;
    }
}
