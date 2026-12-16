<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salinan ringkas organisasi dari SIGET (Wilayah > Klasis > Jemaat > C.K./T.K., dan lembaga).
 * SIGET tetap sumber kebenaran; SULO hanya membaca dan menyimpan salinan untuk
 * daftar penerima, pesanan, dan alamat. Baris tidak pernah dihapus oleh sinkronisasi,
 * hanya dinonaktifkan, supaya pesanan dan pengiriman lama tetap punya rujukan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisasi', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('siget_id')->unique();
            $table->string('kode')->nullable()->index();
            $table->string('nama');
            $table->string('jenis')->index();
            $table->unsignedBigInteger('induk_siget_id')->nullable()->index();
            $table->foreignId('induk_id')->nullable()->constrained('organisasi')->nullOnDelete();
            $table->boolean('aktif')->default(true)->index();
            $table->timestamp('disinkron_pada')->nullable();
            $table->timestamps();
        });

        Schema::create('sinkron_organisasi', function (Blueprint $table) {
            $table->id();
            $table->string('sumber');
            $table->unsignedInteger('jumlah_baris');
            $table->unsignedInteger('jumlah_baru');
            $table->unsignedInteger('jumlah_diubah');
            $table->unsignedInteger('jumlah_dinonaktifkan');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sinkron_organisasi');
        Schema::dropIfExists('organisasi');
    }
};
