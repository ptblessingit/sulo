<?php

namespace Tests\Feature\Terbitan;

use App\Filament\Widgets\PesananStats;
use App\Filament\Widgets\RingkasanStats;
use App\Filament\Widgets\TerbitanStats;
use App\Models\Peran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PetugasTerbitanTest extends TestCase
{
    use RefreshDatabase;

    public function test_petugas_terbitan_hanya_melihat_terbitan_dan_dasbor(): void
    {
        $this->actingAs(User::factory()->peran('petugas_terbitan')->create());

        $this->get('/admin')->assertOk()
            ->assertSee('Terbitan &amp; Distribusi', false)->assertSee('Pesanan jemaat')->assertSee('Kelas harga jemaat')
            ->assertDontSee('Kalkulator HPP')->assertDontSee('Analisis BEP')->assertDontSee('Bahan baku');
        foreach (['/admin/pesanan-jemaat', '/admin/pesanan-jemaat/matriks', '/admin/kelas-harga-jemaat', '/admin/edisi-terbitan', '/admin/terbitan', '/admin/impor-pesanan', '/admin/invoice-terbitan'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['/admin/pesanan', '/admin/pelanggan', '/admin/kalkulator', '/admin/laporan', '/admin/pengaturan', '/admin/pengguna', '/admin/organisasi', '/admin/bahan-baku', '/admin/perhitungan', '/admin/analisis-bep'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->assertTrue(TerbitanStats::canView());
        $this->assertFalse(PesananStats::canView());
        $this->assertFalse(RingkasanStats::canView());

        // Verifikasi boleh; kunci batch, terbitkan invoice, dan catat bayar tidak.
        $u = auth()->user();
        $this->assertTrue($u->can('terbitan_pesanan.verifikasi'));
        $this->assertFalse($u->can('terbitan_pesanan.kunci') || $u->can('invoice_terbitan.buat') || $u->can('pembayaran_terbitan.catat') || $u->can('harga_terbitan.kelola'));
    }

    public function test_migrasi_memberi_izin_terbitan_setara_ke_peran_lama(): void
    {
        DB::table('peran')->where('kode', 'petugas_terbitan')->delete();
        $lama = Peran::create(['kode' => 'kasir_lama', 'nama' => 'Kasir lama', 'izin' => ['pesanan.lihat', 'invoice.buat', 'pembayaran.catat']]);

        (require database_path('migrations/2026_12_21_000002_izin_terbitan_terpisah.php'))->up();

        $this->assertEqualsCanonicalizing(['pesanan.lihat', 'invoice.buat', 'pembayaran.catat', 'terbitan.lihat', 'invoice_terbitan.buat', 'pembayaran_terbitan.catat'], $lama->fresh()->izin);
        $this->assertContains('kelas_harga.kelola', Peran::where('kode', 'petugas_terbitan')->first()->izin);
    }
}
