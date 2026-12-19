<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Terbitan tahap 2 (bagian awal): pesanan per klasis dan per jemaat,
 * plus tabel sementara untuk memulihkan pesanan dari ekspor Excel SIGET
 * setelah insiden ransomware Biznet (Desember 2026).
 *
 * Tiga tabel pertama SENGAJA sama dengan SIGET (nama, kolom, UUID, nilai status).
 * Kolom pelaku (verified_by, changed_by, dst.) berupa teks karena di SIGET berisi UUID
 * pengguna, sedangkan di SULO berisi id angka.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_order_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('publication_edition_id')->constrained('publication_editions')->restrictOnDelete();
            $table->uuid('klasis_organization_id');
            $table->string('status', 30)->default('DRAFT');
            $table->timestamp('verified_at')->nullable();
            $table->string('verified_by', 36)->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->string('locked_by', 36)->nullable();
            $table->timestamp('reopened_at')->nullable();
            $table->string('reopened_by', 36)->nullable();
            $table->string('reopen_reason', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['publication_edition_id', 'klasis_organization_id'], 'publication_order_batch_edition_klasis_unique');
            $table->index(['publication_edition_id', 'status'], 'publication_order_batch_edition_status_idx');
            $table->index('klasis_organization_id');
        });

        Schema::create('publication_edition_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('publication_edition_id')->constrained('publication_editions')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->unsignedInteger('quantity')->default(0);
            $table->unsignedInteger('previous_quantity')->default(0);
            $table->string('change_type', 30)->default('UNCHANGED');
            $table->string('price_class_snapshot', 20)->nullable();
            $table->unsignedBigInteger('unit_price_snapshot')->nullable();
            $table->unsignedBigInteger('subtotal')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('verified_by', 36)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['publication_edition_id', 'organization_id'], 'publication_edition_org_unique');
            $table->index('organization_id');
            $table->index('change_type');
            $table->index('price_class_snapshot', 'publication_order_price_class_snapshot_idx');
        });

        Schema::create('publication_order_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('publication_edition_order_id')->constrained('publication_edition_orders')->cascadeOnDelete();
            $table->foreignUuid('publication_edition_id')->constrained('publication_editions')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->unsignedInteger('old_quantity');
            $table->unsignedInteger('new_quantity');
            $table->integer('quantity_delta');
            $table->string('change_type', 30);
            $table->string('changed_by', 36)->nullable();
            $table->string('source', 50)->default('BULK_ORDER_ENTRY');
            $table->string('reason', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['publication_edition_id', 'organization_id'], 'pub_order_changes_edition_org_idx');
            $table->index('changed_by');
            $table->index('change_type');
        });

        // Pemulihan dari Excel "Daftar Pemesan" SIGET. Baris disimpan apa adanya dulu,
        // lalu dicocokkan ke organisasi setelah data organisasi tersedia.
        Schema::create('impor_pesanan', function (Blueprint $table) {
            $table->id();
            $table->string('nama_berkas');
            $table->string('keterangan_berkas')->nullable();   // judul/cakupan/tanggal cetak dari kepala Excel
            $table->unsignedInteger('jumlah_baris')->default(0);
            $table->timestamp('disimpan_pada')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('impor_pesanan_baris', function (Blueprint $table) {
            $table->id();
            $table->foreignId('impor_pesanan_id')->constrained('impor_pesanan')->cascadeOnDelete();
            $table->unsignedInteger('no_baris');
            $table->string('wilayah')->nullable();
            $table->string('klasis')->nullable();
            $table->string('unit');                 // Jemaat / C.K. / T.K. seperti tertulis di Excel
            $table->string('jenis')->nullable();
            $table->string('item');                 // mis. "MJ-2027 — Membangun Jemaat Edisi 2027"
            $table->string('kode_edisi', 50)->nullable();
            $table->unsignedInteger('jumlah');
            $table->string('telepon', 50)->nullable(); // data pribadi
            $table->string('status', 20)->default('MENUNGGU')->index();
            $table->uuid('organization_id')->nullable(); // UUID SIGET hasil pencocokan
            $table->string('catatan')->nullable();
            $table->foreignUuid('publication_edition_order_id')->nullable()->constrained('publication_edition_orders')->nullOnDelete();
            $table->timestamps();
            $table->index(['impor_pesanan_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impor_pesanan_baris');
        Schema::dropIfExists('impor_pesanan');
        Schema::dropIfExists('publication_order_changes');
        Schema::dropIfExists('publication_edition_orders');
        Schema::dropIfExists('publication_order_batches');
    }
};
