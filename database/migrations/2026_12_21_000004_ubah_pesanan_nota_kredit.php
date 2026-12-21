<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pesanan bisa diubah atas permintaan customer, termasuk setelah batch klasis dikunci (harga tetap).
 * Bila pesanan itu sudah diinvoice: tambahan ditagih lewat invoice susulan, pengurangan lewat
 * nota kredit (SL-NK-<tahun>-<6 digit>) yang mengurangi invoice asalnya. Invoice lama tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_terbitan', function (Blueprint $table) {
            $table->string('jenis', 10)->default('TAGIHAN'); // TAGIHAN | KREDIT
            $table->uuid('invoice_asal_id')->nullable()->index(); // nota kredit: invoice yang dikurangi
            $table->unsignedBigInteger('dikreditkan')->default(0); // tagihan: jumlah nota kredit aktif
        });

        Schema::create('nomor_nota_kredit_terbitan', function (Blueprint $table) {
            $table->unsignedSmallInteger('tahun')->primary();
            $table->unsignedInteger('terakhir')->default(0);
        });

        // Izin mengubah pesanan: diberikan ke peran yang sudah boleh mencatat pesanan jemaat.
        foreach (DB::table('peran')->get() as $p) {
            $izin = json_decode($p->izin ?? '[]', true) ?: [];
            if (in_array('terbitan_pesanan.catat', $izin, true) && ! in_array('terbitan_pesanan.ubah', $izin, true)) {
                $izin[] = 'terbitan_pesanan.ubah';
                DB::table('peran')->where('id', $p->id)->update(['izin' => json_encode(array_values($izin)), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nomor_nota_kredit_terbitan');
        Schema::table('invoice_terbitan', function (Blueprint $table) {
            $table->dropIndex(['invoice_asal_id']);
            $table->dropColumn(['jenis', 'invoice_asal_id', 'dikreditkan']);
        });
    }
};
