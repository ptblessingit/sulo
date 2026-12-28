<?php

namespace App\Support;

/**
 * Katalog izin SULO dan susunan peran bawaan.
 *
 * Izin ditulis per aksi (`modul.aksi`). Peran hanya kumpulan izin dan disimpan
 * di database, jadi isinya bisa diubah admin dari menu Peran tanpa mengubah kode.
 * Izin untuk pesanan, invoice, dan pengiriman sudah disiapkan untuk modul
 * Terbitan & Distribusi yang akan dipindahkan dari SIGET.
 */
final class Izin
{
    /** @return array<string, array<string, string>> grup => [izin => keterangan] */
    public static function katalog(): array
    {
        return [
            'Produksi dan HPP' => [
                'produksi.lihat' => 'Melihat master produksi (bahan baku, jenis stola, proses, overhead, mesin, strategi margin)',
                'produksi.kelola' => 'Mengubah master produksi (selain strategi margin)',
                'margin.kelola' => 'Menetapkan strategi margin dan harga jual',
                'hpp.lihat' => 'Melihat HPP, dasbor, riwayat perhitungan, dan cetak penawaran',
                'hpp.hitung' => 'Memakai kalkulator HPP dan menyimpan perhitungan',
                'hpp.hapus' => 'Menghapus riwayat perhitungan',
                'stok.catat' => 'Mencatat stok bahan masuk, stok opname, dan pemakaian bahan tambahan',
                'produksi.catat' => 'Memajukan tahap produksi pesanan (potong, bordir, jahit, selesai)',
                'laporan.lihat' => 'Melihat dan mengekspor laporan',
            ],
            'Pesanan stola' => [
                'pesanan.lihat' => 'Melihat pesanan stola, pelanggan, dan surat penawaran',
                'pesanan.catat' => 'Mencatat dan mengubah pesanan stola dan pelanggan',
                'pesanan.verifikasi' => 'Mengonfirmasi pesanan stola',
                'pesanan.kunci' => 'Mengunci pesanan stola',
                'pesanan.buka_kunci' => 'Membuka kunci pesanan stola',
                'pesanan.batal' => 'Membatalkan pesanan stola',
            ],
            'Terbitan & Distribusi' => [
                'terbitan.lihat' => 'Melihat terbitan, edisi, kelas harga, pesanan jemaat, dan matriks',
                'katalog.kelola' => 'Mengelola terbitan dan edisi, membuka dan menutup pemesanan edisi',
                'harga_terbitan.kelola' => 'Menetapkan harga edisi (Kelas Kota dan Kelas Desa)',
                'kelas_harga.kelola' => 'Menetapkan dan mengunci kelas harga jemaat (Kota/Desa)',
                'kelas_harga.buka_kunci' => 'Membuka kunci kelas harga jemaat (wajib dengan alasan)',
                'terbitan_pesanan.catat' => 'Mencatat pesanan jemaat: impor Excel dan input massal',
                'terbitan_pesanan.ubah' => 'Mengubah atau menambah pesanan jemaat atas permintaan customer, juga setelah batch dikunci (harga tetap)',
                'terbitan_pesanan.verifikasi' => 'Memverifikasi batch pesanan klasis',
                'terbitan_pesanan.kunci' => 'Mengunci batch klasis (membekukan harga, siap ditagih)',
                'terbitan_pesanan.buka_kunci' => 'Membuka kembali batch klasis ke Draft',
                'invoice_terbitan.lihat' => 'Melihat, mencetak, dan mengirim invoice terbitan lewat WhatsApp',
                'invoice_terbitan.buat' => 'Menerbitkan dan membatalkan invoice terbitan',
                'pembayaran_terbitan.catat' => 'Mencatat pembayaran invoice terbitan',
            ],
            'Keuangan stola' => [
                'invoice.lihat' => 'Melihat invoice pesanan stola',
                'invoice.buat' => 'Membuat dan mengirim invoice pesanan stola',
                'pembayaran.catat' => 'Mencatat pembayaran pesanan stola',
            ],
            'Pengiriman' => [
                'pengiriman.lihat' => 'Melihat batch pengiriman',
                'pengiriman.siapkan' => 'Menyiapkan batch, memilih metode, mencetak label dan daftar kemasan',
                'pengiriman.kirim' => 'Mengisi resi dan menandai pesanan dikirim atau diterima',
                'pengiriman.batal' => 'Membatalkan batch pengiriman',
                'alamat.kelola' => 'Mengelola alamat penerima (alamat pengiriman jemaat)',
                'alamat.impor' => 'Mengimpor alamat dari Excel',
            ],
            'Administrasi' => [
                'organisasi.lihat' => 'Melihat salinan data organisasi dari SIGET',
                'organisasi.sinkron' => 'Menyinkronkan data organisasi dari SIGET',
                'pengguna.kelola' => 'Mengelola pengguna dan peran',
                'pengaturan.kelola' => 'Mengubah pengaturan aplikasi',
            ],
        ];
    }

    /** @return list<string> */
    public static function semua(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::katalog())));
    }

    /** Melihat katalog terbitan, edisi, dan kelas harga. */
    public static function bolehLihatTerbitan(): bool
    {
        $u = auth()->user();

        return (bool) ($u?->can('terbitan.lihat') || $u?->can('katalog.kelola') || $u?->can('harga_terbitan.kelola') || $u?->can('kelas_harga.kelola'));
    }

    public static function dikenal(string $izin): bool
    {
        return in_array($izin, self::semua(), true);
    }

    /** @return array<string, string> izin => keterangan, tanpa grup */
    public static function daftar(): array
    {
        return array_merge(...array_values(self::katalog()));
    }

    /**
     * Peran bawaan. `semua_izin` berarti peran itu otomatis memiliki izin baru yang ditambahkan kelak.
     *
     * @return array<string, array{nama: string, keterangan: string, semua_izin: bool, izin: list<string>}>
     */
    public static function peranBawaan(): array
    {
        $lihat = ['produksi.lihat', 'hpp.lihat', 'laporan.lihat', 'pesanan.lihat', 'invoice.lihat', 'pengiriman.lihat', 'organisasi.lihat', 'terbitan.lihat', 'invoice_terbitan.lihat'];

        return [
            'admin' => [
                'nama' => 'Admin SULO',
                'keterangan' => 'Semua fitur, pengguna dan peran, pengaturan, sinkronisasi organisasi.',
                'semua_izin' => true,
                'izin' => [],
            ],
            'pimpinan' => [
                'nama' => 'Pimpinan',
                'keterangan' => 'Melihat semua data, menetapkan margin, mengunci, membuka kunci, dan membatalkan pesanan, membatalkan pengiriman.',
                'semua_izin' => false,
                'izin' => [...$lihat, 'margin.kelola', 'hpp.hapus', 'pesanan.kunci', 'pesanan.buka_kunci', 'pesanan.batal', 'pengiriman.batal', 'harga_terbitan.kelola', 'kelas_harga.kelola', 'kelas_harga.buka_kunci', 'terbitan_pesanan.kunci', 'terbitan_pesanan.buka_kunci'],
            ],
            'petugas_pesanan' => [
                'nama' => 'Petugas Pesanan',
                'keterangan' => 'Katalog dan edisi, mencatat dan memverifikasi pesanan.',
                'semua_izin' => false,
                'izin' => ['katalog.kelola', 'pesanan.lihat', 'pesanan.catat', 'pesanan.verifikasi', 'organisasi.lihat',
                    'terbitan.lihat', 'terbitan_pesanan.catat', 'terbitan_pesanan.ubah', 'terbitan_pesanan.verifikasi'],
            ],
            'petugas_terbitan' => [
                'nama' => 'Petugas Terbitan',
                'keterangan' => 'Hanya Terbitan & Distribusi: edisi, kelas harga jemaat, alamat pengiriman, pesanan jemaat (impor, verifikasi, ubah atas permintaan customer), melihat dan mencetak invoice.',
                'semua_izin' => false,
                'izin' => ['terbitan.lihat', 'katalog.kelola', 'kelas_harga.kelola', 'alamat.kelola', 'terbitan_pesanan.catat', 'terbitan_pesanan.ubah', 'terbitan_pesanan.verifikasi', 'invoice_terbitan.lihat'],
            ],
            'keuangan' => [
                'nama' => 'Keuangan',
                'keterangan' => 'Invoice dan pembayaran; melihat pesanan dan HPP.',
                'semua_izin' => false,
                'izin' => ['invoice.lihat', 'invoice.buat', 'pembayaran.catat', 'pesanan.lihat', 'hpp.lihat', 'laporan.lihat', 'organisasi.lihat', 'harga_terbitan.kelola',
                    'kelas_harga.kelola', 'kelas_harga.buka_kunci', 'terbitan.lihat', 'terbitan_pesanan.kunci', 'invoice_terbitan.lihat', 'invoice_terbitan.buat', 'pembayaran_terbitan.catat'],
            ],
            'petugas_pengiriman' => [
                'nama' => 'Petugas Gudang & Pengiriman',
                'keterangan' => 'Menyiapkan dan mengirim batch, label, daftar kemasan, alamat penerima.',
                'semua_izin' => false,
                'izin' => ['pengiriman.lihat', 'pengiriman.siapkan', 'pengiriman.kirim', 'alamat.kelola', 'alamat.impor', 'pesanan.lihat', 'organisasi.lihat', 'terbitan.lihat'],
            ],
            'petugas_produksi' => [
                'nama' => 'Petugas Produksi',
                'keterangan' => 'Bahan baku, harga dan stok, proses, mesin, overhead, kalkulator HPP, tahap produksi pesanan.',
                'semua_izin' => false,
                'izin' => ['produksi.lihat', 'produksi.kelola', 'hpp.lihat', 'hpp.hitung', 'laporan.lihat', 'stok.catat', 'produksi.catat', 'pesanan.lihat'],
            ],
            'pembaca' => [
                'nama' => 'Pembaca',
                'keterangan' => 'Hanya melihat data dan laporan.',
                'semua_izin' => false,
                'izin' => $lihat,
            ],
        ];
    }
}
