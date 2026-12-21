<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kelas harga jemaat bisa dikunci (manual per klasis/terpilih, atau otomatis saat batch klasis dikunci),
 * dan setiap perubahan dicatat. Membuka kunci butuh izin `kelas_harga.buka_kunci` dan alasan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publication_congregation_price_classes', function (Blueprint $table) {
            $table->timestamp('locked_at')->nullable();
            $table->string('locked_by', 36)->nullable();
            $table->string('lock_source', 20)->nullable(); // MANUAL | BATCH
        });

        Schema::create('publication_price_class_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('organization_id');
            $table->string('action', 20); // TETAPKAN | KOSONGKAN | KUNCI | BUKA
            $table->string('from_class', 20)->nullable();
            $table->string('to_class', 20)->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('user_id', 36)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['organization_id', 'created_at'], 'publication_price_class_log_org_idx');
        });

        // Kelas yang harganya sudah dibekukan di batch terkunci langsung ikut terkunci.
        $orgs = DB::table('publication_edition_orders')->whereNotNull('price_class_snapshot')->distinct()->pluck('organization_id');
        foreach ($orgs->chunk(500) as $chunk) {
            DB::table('publication_congregation_price_classes')->whereIn('organization_id', $chunk->all())->whereNull('locked_at')
                ->update(['locked_at' => now(), 'lock_source' => 'BATCH']);
        }

        // Izin membuka kunci: peran yang boleh membuka kunci batch klasis, plus Keuangan.
        foreach (DB::table('peran')->get() as $p) {
            $izin = json_decode($p->izin ?? '[]', true) ?: [];
            if ((in_array('terbitan_pesanan.buka_kunci', $izin, true) || $p->kode === 'keuangan') && ! in_array('kelas_harga.buka_kunci', $izin, true)) {
                $izin[] = 'kelas_harga.buka_kunci';
                DB::table('peran')->where('id', $p->id)->update(['izin' => json_encode(array_values($izin)), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_price_class_logs');
        Schema::table('publication_congregation_price_classes', function (Blueprint $table) {
            $table->dropColumn(['locked_at', 'locked_by', 'lock_source']);
        });
    }
};
