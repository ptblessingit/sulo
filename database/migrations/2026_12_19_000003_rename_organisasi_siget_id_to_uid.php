<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Setelah database SIGET hilang (ransomware Biznet, Des 2026), SULO menyinkronkan
 * organisasi langsung dari SIMPEG. Kunci organisasi tidak lagi berasal dari SIGET,
 * jadi kolomnya dinamai netral: `uid` (UUID rujukan organisasi).
 *
 * Untuk organisasi dari SIMPEG, `uid` = UUID v5 yang diturunkan dari id SIMPEG
 * (selalu sama untuk id yang sama). Kolom `organization_id` di tabel Terbitan
 * tetap merujuk ke `uid` ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisasi', function (Blueprint $table) {
            $table->renameColumn('siget_id', 'uid');
        });
        Schema::table('organisasi', function (Blueprint $table) {
            $table->renameColumn('induk_siget_id', 'induk_uid');
        });
    }

    public function down(): void
    {
        Schema::table('organisasi', function (Blueprint $table) {
            $table->renameColumn('uid', 'siget_id');
        });
        Schema::table('organisasi', function (Blueprint $table) {
            $table->renameColumn('induk_uid', 'induk_siget_id');
        });
    }
};
