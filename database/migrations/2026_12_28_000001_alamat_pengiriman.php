<?php

use App\Models\AlamatOrganisasi;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alamat pengiriman: status kelengkapan (lengkap / hanya nama gereja / kosong) dan pilihan
 * "kirim lewat Jemaat induk" untuk C.K./T.K. Petugas Terbitan mendapat izin alamat.kelola.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alamat_organisasi', function (Blueprint $table) {
            $table->boolean('lewat_induk')->default(false)->after('kode_pos');
            $table->string('kelengkapan', 10)->nullable()->index()->after('lewat_induk'); // LENGKAP | NAMA | KOSONG
        });

        AlamatOrganisasi::with('organisasi')->chunkById(500, function ($baris) {
            foreach ($baris as $a) {
                $a->kelengkapan = AlamatOrganisasi::hitungKelengkapan($a->alamat, [$a->organisasi?->nama, $a->nama_penerima]);
                $a->saveQuietly();
            }
        });

        foreach (DB::table('peran')->where('kode', 'petugas_terbitan')->get() as $p) {
            $izin = json_decode($p->izin ?? '[]', true) ?: [];
            if (! in_array('alamat.kelola', $izin, true)) {
                $izin[] = 'alamat.kelola';
                DB::table('peran')->where('id', $p->id)->update(['izin' => json_encode(array_values($izin)), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('alamat_organisasi', function (Blueprint $table) {
            $table->dropIndex(['kelengkapan']);
            $table->dropColumn(['lewat_induk', 'kelengkapan']);
        });
    }
};
