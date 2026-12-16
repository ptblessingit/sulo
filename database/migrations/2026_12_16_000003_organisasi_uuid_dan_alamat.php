<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menyesuaikan salinan organisasi dengan SIGET yang sebenarnya:
 * - id organisasi SIGET berupa UUID (bukan angka);
 * - Terbitan memakai urutan resmi (sort_order), status, nama singkat, dan nama jenis;
 * - alamat organisasi tetap milik SIGET dan disalin ke `alamat_organisasi`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisasi', function (Blueprint $table) {
            $table->string('siget_id', 64)->change();
            $table->string('induk_siget_id', 64)->nullable()->change();
            $table->string('nama_singkat')->nullable()->after('nama');
            $table->string('jenis_nama')->nullable()->after('jenis');
            $table->unsignedInteger('urutan')->nullable()->after('induk_id');
            $table->string('status', 30)->nullable()->after('urutan');
        });

        Schema::create('alamat_organisasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisasi_id')->unique()->constrained('organisasi')->cascadeOnDelete();
            $table->string('nama_penerima')->nullable();
            $table->string('telepon')->nullable();
            $table->text('alamat')->nullable();
            $table->string('desa')->nullable();
            $table->string('kecamatan')->nullable();
            $table->string('kabupaten')->nullable();
            $table->string('provinsi')->nullable();
            $table->string('kode_pos', 20)->nullable();
            $table->string('sumber', 30)->nullable();
            $table->timestamp('diperbarui_siget_pada')->nullable();
            $table->timestamp('disinkron_pada')->nullable();
            $table->timestamps();
        });

        Schema::table('sinkron_organisasi', function (Blueprint $table) {
            $table->unsignedInteger('jumlah_alamat')->nullable()->after('jumlah_dinonaktifkan');
        });
    }

    public function down(): void
    {
        Schema::table('sinkron_organisasi', fn (Blueprint $table) => $table->dropColumn('jumlah_alamat'));
        Schema::dropIfExists('alamat_organisasi');
        Schema::table('organisasi', function (Blueprint $table) {
            $table->dropColumn(['nama_singkat', 'jenis_nama', 'urutan', 'status']);
        });
    }
};
