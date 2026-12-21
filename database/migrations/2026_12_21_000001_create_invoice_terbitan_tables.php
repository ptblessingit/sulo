<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invoice terbitan PT SULO: satu invoice per Jemaat/C.K./T.K., berisi satu edisi atau gabungan beberapa edisi,
 * dari batch klasis yang sudah dikunci. Nomor SL-INV-<tahun>-<6 digit>. Pembayaran dicatat per invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_terbitan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nomor', 40)->unique();
            $table->unsignedSmallInteger('tahun');
            $table->uuid('organization_id');
            $table->uuid('klasis_organization_id');
            // Salinan saat invoice dibuat, supaya dokumen tidak berubah bila data organisasi berubah.
            $table->string('penerima_nama');
            $table->string('penerima_jenis', 40)->nullable();
            $table->string('klasis_nama');
            $table->string('wilayah_nama')->nullable();
            $table->string('kelas_harga', 20)->nullable();
            $table->string('kontak_telepon', 30)->nullable();
            $table->date('tanggal');
            $table->date('jatuh_tempo')->nullable();
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('dibayar')->default(0);
            $table->string('status', 20)->default('TERBIT');
            $table->string('dibuat_oleh', 36)->nullable();
            $table->timestamp('dibatalkan_pada')->nullable();
            $table->string('dibatalkan_oleh', 36)->nullable();
            $table->string('alasan_batal', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['tahun', 'klasis_organization_id']);
            $table->index('organization_id');
            $table->index('status');
        });

        Schema::create('invoice_terbitan_baris', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('invoice_terbitan_id')->constrained('invoice_terbitan')->cascadeOnDelete();
            $table->foreignUuid('publication_edition_order_id')->constrained('publication_edition_orders')->restrictOnDelete();
            $table->foreignUuid('publication_edition_id')->constrained('publication_editions')->restrictOnDelete();
            $table->string('kode_edisi', 40);
            $table->string('nama_terbitan');
            $table->unsignedInteger('jumlah');
            $table->unsignedBigInteger('harga');
            $table->unsignedBigInteger('subtotal');
            $table->timestamps();
            $table->index('publication_edition_order_id');
        });

        Schema::create('pembayaran_invoice_terbitan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('invoice_terbitan_id')->constrained('invoice_terbitan')->cascadeOnDelete();
            $table->date('tanggal');
            $table->unsignedBigInteger('jumlah');
            $table->string('metode', 30)->default('TRANSFER');
            $table->string('referensi', 120)->nullable();
            $table->string('catatan', 255)->nullable();
            $table->string('dicatat_oleh', 36)->nullable();
            $table->timestamps();
        });

        Schema::create('nomor_invoice_terbitan', function (Blueprint $table) {
            $table->unsignedSmallInteger('tahun')->primary();
            $table->unsignedInteger('terakhir')->default(0);
        });

        Schema::table('pengaturan', function (Blueprint $table) {
            $table->unsignedInteger('jatuh_tempo_invoice_hari')->default(30);
            $table->string('penanda_tangan_invoice')->nullable();
            $table->string('kertas_dot_matrix', 20)->default('SETENGAH');
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan', function (Blueprint $table) {
            $table->dropColumn(['jatuh_tempo_invoice_hari', 'penanda_tangan_invoice', 'kertas_dot_matrix']);
        });
        Schema::dropIfExists('nomor_invoice_terbitan');
        Schema::dropIfExists('pembayaran_invoice_terbitan');
        Schema::dropIfExists('invoice_terbitan_baris');
        Schema::dropIfExists('invoice_terbitan');
    }
};
