<?php

use App\Support\Izin;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Izin Terbitan & Distribusi dipisah dari izin pesanan stola, supaya petugas terbitan tidak melihat
 * pesanan stola, HPP, atau produksi. Peran yang sudah ada mendapat izin terbitan yang setara,
 * jadi tidak ada yang kehilangan akses. Peran baru: Petugas Terbitan.
 */
return new class extends Migration
{
    private const SETARA = [
        'pesanan.lihat' => ['terbitan.lihat'],
        'katalog.kelola' => ['terbitan.lihat'],
        'harga_terbitan.kelola' => ['terbitan.lihat', 'kelas_harga.kelola'],
        'pesanan.catat' => ['terbitan_pesanan.catat'],
        'pesanan.verifikasi' => ['terbitan_pesanan.verifikasi'],
        'pesanan.kunci' => ['terbitan_pesanan.kunci'],
        'pesanan.buka_kunci' => ['terbitan_pesanan.buka_kunci'],
        'invoice.lihat' => ['invoice_terbitan.lihat'],
        'invoice.buat' => ['invoice_terbitan.buat'],
        'pembayaran.catat' => ['pembayaran_terbitan.catat'],
    ];

    public function up(): void
    {
        foreach (DB::table('peran')->get() as $p) {
            $izin = json_decode($p->izin ?? '[]', true) ?: [];
            $baru = $izin;
            foreach ($izin as $i) {
                array_push($baru, ...(self::SETARA[$i] ?? []));
            }
            $baru = array_values(array_unique($baru));
            if ($baru !== $izin) {
                DB::table('peran')->where('id', $p->id)->update(['izin' => json_encode($baru), 'updated_at' => now()]);
            }
        }

        $b = Izin::peranBawaan()['petugas_terbitan'];
        if (DB::table('peran')->where('kode', 'petugas_terbitan')->doesntExist()) {
            DB::table('peran')->insert(['kode' => 'petugas_terbitan', 'nama' => $b['nama'], 'keterangan' => $b['keterangan'],
                'semua_izin' => false, 'izin' => json_encode($b['izin']), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('peran')->where('kode', 'petugas_terbitan')->delete();
    }
};
