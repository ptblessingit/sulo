<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Enums\PublicationPriceClass;
use App\Filament\Resources\Terbitan\KelasHargaJemaatResource;
use App\Models\Organisasi;
use App\Models\PublicationCongregationPriceClass;
use Filament\Resources\Pages\ListRecords;

class ListKelasHargaJemaat extends ListRecords
{
    protected static string $resource = KelasHargaJemaatResource::class;

    public function getSubheading(): ?string
    {
        $total = Organisasi::whereIn('jenis', Organisasi::JENIS_PEMESAN)->where('aktif', true)->count();
        if ($total === 0) {
            return 'Belum ada data jemaat. Sinkronkan organisasi dari SIGET di menu Administrasi → Organisasi.';
        }
        $kelas = PublicationCongregationPriceClass::query()
            ->whereIn('organization_id', Organisasi::whereIn('jenis', Organisasi::JENIS_PEMESAN)->where('aktif', true)->select('siget_id'))
            ->selectRaw('price_class, count(*) as n')->groupBy('price_class')->pluck('n', 'price_class');
        $kota = (int) ($kelas[PublicationPriceClass::City->value] ?? 0);
        $desa = (int) ($kelas[PublicationPriceClass::Village->value] ?? 0);

        return "{$total} Jemaat/C.K./T.K. aktif: {$kota} Kelas Kota, {$desa} Kelas Desa, ".($total - $kota - $desa).' belum diklasifikasi.';
    }
}
