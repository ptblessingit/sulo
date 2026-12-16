<?php

namespace Tests\Feature;

use App\Filament\Pages\AnalisisBep;
use App\Models\JenisStola;
use App\Models\StrategiMargin;
use App\Models\User;
use App\Services\LaporanService;
use Database\Seeders\ContohDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AnalisisBepTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContohDataSeeder::class);
    }

    public function test_bep_per_jenis_sesuai_dokumen(): void
    {
        $a = app(LaporanService::class)->analisisBep(StrategiMargin::where('nama', 'Markup 40%')->first(), 1000000);
        $standar = collect($a['rows'])->firstWhere('nama', 'Stola Bordir Standar');

        $this->assertEquals(7000000, $a['biaya_tetap']);
        $this->assertEquals(257000, $standar['harga']);
        $this->assertEquals(148334, $standar['variabel']);
        $this->assertEquals(108666, $standar['kontribusi']);
        $this->assertEquals(65, $standar['bep_unit']);              // 7.000.000 / 108.666 = 64,4
        $this->assertEquals(65 * 257000, $standar['bep_rp']);
        $this->assertEquals(74, $standar['unit_target']);           // 8.000.000 / 108.666 = 73,6
        $this->assertNull($a['campuran']);
    }

    public function test_bep_gabungan_dengan_komposisi_penjualan(): void
    {
        $polos = JenisStola::where('kode', 'ST-01')->first();
        $standar = JenisStola::where('kode', 'ST-02')->first();
        $a = app(LaporanService::class)->analisisBep(StrategiMargin::where('nama', 'Markup 40%')->first(), 0, [$polos->id => 50, $standar->id => 50]);

        $kPolos = collect($a['rows'])->firstWhere('id', $polos->id)['kontribusi'];
        $kStandar = collect($a['rows'])->firstWhere('id', $standar->id)['kontribusi'];
        $rata = ($kPolos + $kStandar) / 2;

        $this->assertEquals(100, $a['campuran']['total_porsi']);
        $this->assertEquals((int) ceil(7000000 / $rata), $a['campuran']['bep_total']);
        $this->assertEquals(50 * $kPolos + 50 * $kStandar - 7000000, $a['campuran']['laba_perkiraan']);
        $this->assertCount(2, $a['campuran']['per_jenis']);
    }

    public function test_halaman_dan_ekspor(): void
    {
        $this->actingAs(User::factory()->peran('admin')->create());
        $standar = JenisStola::where('kode', 'ST-02')->first();

        Livewire::test(AnalisisBep::class)
            ->set('data.target_laba', 1000000)
            ->set("data.porsi.{$standar->id}", 80)
            ->assertSee('65 unit')
            ->assertSee('BEP gabungan');

        $this->get('/admin/analisis-bep')->assertOk();
        $q = ['target' => 1000000, 'porsi' => [$standar->id => 80]];
        $this->get(route('laporan.pdf', $q))->assertOk();
        $this->get(route('laporan.excel', $q))->assertOk();
        $this->get('/admin/profile')->assertOk();
    }
}
