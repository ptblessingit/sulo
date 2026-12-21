<?php

namespace App\Support;

use App\Models\InvoiceTerbitan;
use App\Models\Pengaturan;

/**
 * Invoice sebagai teks polos 80 kolom (10 cpi) untuk printer dot matrix di kertas continuous
 * 9,5 × 5,5 inci (setengah) atau 9,5 × 11 inci (penuh). Dicetak lewat driver Generic / Text Only.
 */
class InvoiceDotMatrix
{
    public const LEBAR = 80;

    /** Baris per halaman pada 6 baris per inci. */
    public static function barisHalaman(string $kertas): int
    {
        return $kertas === 'PENUH' ? 66 : 33;
    }

    public static function teks(InvoiceTerbitan $inv, Pengaturan $set): string
    {
        $rp = fn (int $v) => number_format($v, 0, ',', '.');
        $L = [];
        $L[] = self::kr(mb_strtoupper((string) $set->nama_perusahaan ?: 'PT SULO'), $inv->judul().($inv->susulan() ? ' SUSULAN' : ''));
        $alamat = array_values(array_filter(preg_split('/\R/', (string) $set->alamat_perusahaan) ?: []));
        $L[] = self::kr($alamat[0] ?? '', 'No : '.$inv->nomor);
        $L[] = self::kr($set->telepon_perusahaan ? 'Telp. '.$set->telepon_perusahaan : ($alamat[1] ?? ''), 'Tgl: '.$inv->tanggal->format('d-m-Y'));
        $L[] = self::kr('', $inv->kredit() ? 'Mengurangi: '.$inv->asal?->nomor : ($inv->jatuh_tempo ? 'Jatuh tempo: '.$inv->jatuh_tempo->format('d-m-Y') : ''));
        $L[] = str_repeat('=', self::LEBAR);
        $L[] = self::potong('Kepada : '.$inv->penerima_nama);
        $L[] = self::kr(self::potong('         '.$inv->klasis_nama.($inv->wilayah_nama ? ' - '.$inv->wilayah_nama : ''), 58),
            $inv->kelas_harga ? 'Kelas: '.($inv->kelas_harga === 'CITY' ? 'KOTA' : 'DESA') : '');
        $L[] = str_repeat('-', self::LEBAR);
        $L[] = sprintf('%-3s %-40s %5s %13s %14s', 'No', 'Terbitan', 'Eks', 'Harga', 'Subtotal');
        $L[] = str_repeat('-', self::LEBAR);
        foreach ($inv->baris as $i => $b) {
            $L[] = sprintf('%-3s %-40s %5s %13s %14s', $i + 1, self::potong($b->nama_terbitan.' ('.$b->kode_edisi.')', 40),
                $b->jumlah, $rp($b->harga), $rp($b->subtotal));
        }
        $L[] = str_repeat('-', self::LEBAR);
        if ($inv->kredit()) {
            $L[] = self::kr('', 'TOTAL PENGURANG  Rp '.$rp($inv->total));
        } else {
            $L[] = self::kr('', 'TOTAL  Rp '.$rp($inv->total));
            foreach ($inv->notaKredit as $nk) {
                $L[] = self::kr('', 'Nota kredit '.$nk->nomor.'  -Rp '.$rp($nk->total));
            }
            if ($inv->dikreditkan > 0) {
                $L[] = self::kr('', 'TAGIHAN BERSIH  Rp '.$rp($inv->tagihanBersih()));
            }
        }
        foreach (self::bungkus('Terbilang: '.Terbilang::rupiah($inv->kredit() ? $inv->total : $inv->tagihanBersih())) as $t) {
            $L[] = $t;
        }
        $L[] = '';
        if ($inv->kredit()) {
            $L[] = self::kr(self::potong('Mengurangi tagihan invoice '.$inv->asal?->nomor.'.', 58), 'Hormat kami,');
            $L[] = self::potong('Alasan: '.($inv->metadata['alasan'] ?? 'pesanan dikurangi'), 58);
        } else {
            $rek = array_values(array_filter(preg_split('/\R/', (string) $set->rekening_bank) ?: []));
            $L[] = self::kr(self::potong('Pembayaran: '.($rek[0] ?? '[REKENING DI PENGATURAN]'), 58), 'Hormat kami,');
            $L[] = self::potong('            '.($rek[1] ?? 'Tulis nomor invoice di berita transfer.'), 58);
        }
        $L[] = '';
        $L[] = self::kr('', '____________________');
        $L[] = self::kr('Lembar 1: Jemaat   Lembar 2: Arsip PT SULO', self::potong((string) ($set->penanda_tangan_invoice ?: 'Keuangan PT SULO'), 20));

        return implode("\r\n", array_map(fn ($l) => rtrim($l), $L))."\r\n";
    }

    private static function kr(string $kiri, string $kanan): string
    {
        $kiri = self::potong($kiri, self::LEBAR - mb_strlen($kanan) - 1);

        return $kiri.str_repeat(' ', max(1, self::LEBAR - mb_strlen($kiri) - mb_strlen($kanan))).$kanan;
    }

    private static function potong(string $s, int $max = self::LEBAR): string
    {
        $s = self::ascii($s);

        return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1).'~' : $s;
    }

    /** @return list<string> */
    private static function bungkus(string $s): array
    {
        return explode("\n", wordwrap(self::ascii($s), self::LEBAR, "\n", true));
    }

    /** Printer dot matrix mode teks hanya aman dengan ASCII: tanda kutip miring dan pisah diganti. */
    private static function ascii(string $s): string
    {
        $s = strtr($s, ['’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '·' => '-', '…' => '...']);

        return preg_replace('/[^\x20-\x7E]/', '?', $s);
    }
}
