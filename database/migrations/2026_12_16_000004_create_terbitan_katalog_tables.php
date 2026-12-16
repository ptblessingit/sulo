<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Terbitan & Distribusi tahap 1: katalog terbitan, edisi, harga edisi, kelas harga jemaat.
 *
 * Nama tabel, kolom, UUID, dan nilai status SENGAJA sama dengan SIGET
 * supaya data produksi bisa disalin apa adanya pada hari peralihan.
 * `organization_id` berisi UUID organisasi SIGET (= organisasi.siget_id di SULO),
 * tanpa foreign key, sama seperti di SIGET.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('cycle_type', 30);
            $table->unsignedTinyInteger('editions_per_year')->default(1);
            $table->boolean('carry_forward_orders')->default(false);
            $table->unsignedTinyInteger('default_shipping_month')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('is_active');
            $table->index('cycle_type');
            $table->index(['is_active', 'carry_forward_orders'], 'publications_active_carry_forward_idx');
        });

        Schema::create('publication_editions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('publication_id')->constrained('publications')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('sequence');
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->date('planned_shipping_date')->nullable();
            $table->date('actual_shipping_date')->nullable();
            $table->string('status', 30)->default('DRAFT');
            $table->unsignedBigInteger('unit_price')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['publication_id', 'year', 'sequence'], 'publication_edition_sequence_unique');
            $table->index(['publication_id', 'year']);
            $table->index('status');
        });

        Schema::create('publication_edition_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('publication_edition_id')->constrained('publication_editions')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('price_class', 20);
            $table->unsignedBigInteger('unit_price');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['publication_edition_id', 'price_class'], 'publication_edition_price_class_unique');
            $table->index('price_class');
        });

        Schema::create('publication_congregation_price_classes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('price_class', 20);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique('organization_id', 'publication_congregation_price_class_org_unique');
            $table->index('price_class', 'publication_congregation_price_class_idx');
        });

        // Izin baru untuk peran bawaan yang sudah ada di database.
        $tambah = ['pimpinan' => ['harga_terbitan.kelola'], 'keuangan' => ['harga_terbitan.kelola']];
        foreach ($tambah as $kode => $izinBaru) {
            $peran = DB::table('peran')->where('kode', $kode)->first();
            if ($peran) {
                $izin = array_values(array_unique([...json_decode($peran->izin ?? '[]', true) ?: [], ...$izinBaru]));
                DB::table('peran')->where('id', $peran->id)->update(['izin' => json_encode($izin)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_congregation_price_classes');
        Schema::dropIfExists('publication_edition_prices');
        Schema::dropIfExists('publication_editions');
        Schema::dropIfExists('publications');
    }
};
