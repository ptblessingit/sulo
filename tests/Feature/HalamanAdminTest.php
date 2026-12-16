<?php

namespace Tests\Feature;

use App\Filament\Pages\Kalkulator;
use App\Filament\Pages\Pengaturan;
use App\Models\JenisStola;
use App\Models\Pengaturan as PengaturanModel;
use App\Models\Perhitungan;
use App\Models\StrategiMargin;
use App\Models\User;
use Database\Seeders\ContohDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HalamanAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContohDataSeeder::class);
        $this->actingAs(User::factory()->peran('admin')->create());
    }

    public function test_semua_halaman_terbuka(): void
    {
        $j = JenisStola::first();
        foreach (['/admin', '/admin/kalkulator', '/admin/laporan', '/admin/pengaturan', '/admin/bahan-baku', '/admin/bahan-baku/create',
            '/admin/jenis-stola', "/admin/jenis-stola/{$j->id}/edit", '/admin/proses-produksi', '/admin/biaya-overhead',
            '/admin/mesin', '/admin/strategi-margin', '/admin/perhitungan',
            '/admin/pengguna', '/admin/pengguna/create', '/admin/peran', '/admin/peran/1/edit', '/admin/organisasi'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        auth()->logout();
        $this->get('/admin/cetak/laporan.pdf')->assertRedirect('/admin/login');
    }

    public function test_kalkulator_menyimpan_perhitungan_dan_cetak(): void
    {
        $jenis = JenisStola::where('kode', 'ST-02')->first();
        $strategi = StrategiMargin::where('nama', 'Markup 40%')->first();

        Livewire::test(Kalkulator::class)
            ->set('data.jenis_stola_id', $jenis->id)
            ->set('data.strategi_margin_id', $strategi->id)
            ->set('data.jumlah', 40)
            ->assertSee('Rp 257.000')
            ->call('simpan');

        $p = Perhitungan::firstOrFail();
        $this->assertEquals(257000 * 40, (float) $p->total_penjualan);
        $this->assertEquals('HPP-0001', $p->nomor);

        $this->get("/admin/cetak/penawaran/{$p->id}")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/admin/cetak/laporan.pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/admin/cetak/laporan.xlsx')->assertOk()->assertDownload('laporan-hpp-stola.xlsx');
    }

    public function test_pengaturan_tersimpan(): void
    {
        Livewire::test(Pengaturan::class)
            ->set('data.metode_alokasi_overhead', 'per_menit')
            ->set('data.total_menit_produksi_per_bulan', 28000)
            ->set('data.ppn_persen', 11)
            ->callAction('simpan');

        $this->assertEquals('per_menit', PengaturanModel::aktif()->metode_alokasi_overhead);
        $this->assertEquals(11, (float) PengaturanModel::aktif()->ppn_persen);
    }
}
