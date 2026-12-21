<?php

namespace App\Support;

use App\Enums\PublicationEditionStatus;
use App\Models\PublicationEdition;

/** Tautan formulir pesanan publik untuk dibagikan dari dalam aplikasi. */
class TautanPesanan
{
    /** @return array{url: string, aktif: bool, edisi: list<array{kode: string, nama: string, dibuka: bool}>, pesan: string} */
    public static function info(): array
    {
        $url = route('pesan-terbitan.show');
        $edisi = [];
        foreach (['mj' => 'MJ', 'rh' => 'RH'] as $kunci => $kodeTerbitan) {
            $e = PublicationEdition::with('publication')->where('code', config('terbitan.pesanan_publik.'.$kunci))
                ->whereHas('publication', fn ($q) => $q->where('code', $kodeTerbitan))->first();
            if ($e) {
                $edisi[] = ['kode' => $e->code, 'nama' => $e->name, 'dibuka' => $e->status === PublicationEditionStatus::OpenForOrder];
            }
        }
        $nyala = (bool) config('terbitan.pesanan_publik.aktif');
        $dibuka = collect($edisi)->where('dibuka', true);
        $judul = $dibuka->pluck('nama')->implode(' dan ') ?: 'terbitan';

        return [
            'url' => $url,
            'aktif' => $nyala && $dibuka->isNotEmpty(),
            'nyala' => $nyala,
            'edisi' => $edisi,
            'pesan' => "Shalom Bapak/Ibu, pemesanan {$judul} untuk Jemaat, Cabang Kebaktian, dan Tempat Kebaktian dapat dilakukan melalui tautan berikut:\n{$url}\n\nSatu tautan untuk semua jemaat. Untuk perubahan pesanan, silakan hubungi "
                .config('terbitan.pesanan_publik.kontak.nama').' ('.config('terbitan.pesanan_publik.kontak.tampil').'). Terima kasih.',
        ];
    }
}
