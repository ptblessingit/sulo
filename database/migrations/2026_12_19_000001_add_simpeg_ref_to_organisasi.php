<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rujukan organisasi di SIMPEG (API Referensi), diteruskan oleh SIGET.
 * Alur data: SIMPEG → SIGET → SULO. Kunci tetap `siget_id`;
 * id SIMPEG hanya keterangan untuk pencocokan dan laporan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisasi', function (Blueprint $table) {
            $table->string('simpeg_id', 150)->nullable()->index()->after('siget_id');
            $table->string('simpeg_kode', 150)->nullable()->after('simpeg_id');
            $table->timestamp('simpeg_disinkron_pada')->nullable()->after('simpeg_kode');
        });
    }

    public function down(): void
    {
        Schema::table('organisasi', function (Blueprint $table) {
            $table->dropIndex(['simpeg_id']);
            $table->dropColumn(['simpeg_id', 'simpeg_kode', 'simpeg_disinkron_pada']);
        });
    }
};
