<?php

namespace Tests\Feature;

use App\Filament\Resources\BahanBakus\Pages\ListBahanBakus;
use App\Filament\Resources\Pesanans\Pages\ListPesanans;
use App\Filament\Widgets\PapanProduksi;
use App\Filament\Widgets\PenjualanBulanan;
use App\Models\BahanBaku;
use App\Models\JenisStola;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\User;
use Database\Seeders\ContohDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KendaliBiayaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContohDataSeeder::class);
        $this->actingAs(User::factory()->peran('admin')->create());
    }

    private function kain(): BahanBaku
    {
        return BahanBaku::where('kode', 'BB-01')->first();
    }

    private function pesanan(int $qty = 40): Pesanan
    {
        $p = Pesanan::create(['pelanggan_id' => Pelanggan::create(['nama' => 'Jemaat Elim'])->id, 'tanggal' => now()->toDateString(), 'status' => 'dikonfirmasi']);
        $p->items()->create(['jenis_stola_id' => JenisStola::where('kode', 'ST-02')->value('id'), 'jumlah' => $qty,
            'hpp_per_unit' => 183334, 'bahan_per_unit' => 108334, 'upah_per_unit' => 40000, 'overhead_per_unit' => 35000, 'harga_satuan' => 257000]);
        $p->hitungUlang();

        return $p->fresh();
    }

    public function test_stok_awal_contoh(): void
    {
        $this->assertEquals(150, (float) $this->kain()->stok);
        $this->assertFalse(BahanBaku::where('kategori', 'listrik')->first()->lacak_stok);
    }

    public function test_stok_terpotong_saat_produksi_dan_kembali_saat_batal(): void
    {
        $p = $this->pesanan(40);
        $list = Livewire::test(ListPesanans::class);
        $list->callTableAction('lanjut', $p);   // dikonfirmasi -> potong

        // 1,2 m × 1,05 × 40 = 50,4 m
        $this->assertEquals(150 - 50.4, (float) $this->kain()->stok);
        $this->assertTrue($p->fresh()->stok_dipotong);

        $list->callTableAction('lanjut', $p);   // potong -> bordir: tidak dipotong lagi
        $this->assertEquals(99.6, (float) $this->kain()->stok);

        $listrik = BahanBaku::where('kategori', 'listrik')->first();
        $this->assertEquals(0, (float) $listrik->fresh()->stok);   // tidak dilacak
        $this->assertDatabaseHas('mutasi_stok', ['bahan_baku_id' => $listrik->id, 'pesanan_id' => $p->id]);   // tapi biayanya tercatat

        $list->callTableAction('batal', $p);
        $this->assertEquals(150, (float) $this->kain()->stok);
        $this->assertFalse($p->fresh()->stok_dipotong);
    }

    public function test_bahan_aktual_sama_dengan_perkiraan_bila_tanpa_tambahan(): void
    {
        $p = $this->pesanan(40);
        $p->ubahStatus('potong');
        $a = $p->fresh()->analisisBiaya();

        $this->assertEqualsWithDelta(108334 * 40, $a['aktual']['bahan'], 40);   // pembulatan per unit
        $this->assertEqualsWithDelta($a['laba_perkiraan'], $a['laba_aktual'], 40);
    }

    public function test_pemakaian_tambahan_dan_upah_aktual_mengurangi_laba(): void
    {
        $p = $this->pesanan(40);
        $p->ubahStatus('potong');
        $sebelum = $p->fresh()->analisisBiaya()['laba_aktual'];

        Livewire::test(ListPesanans::class)->callTableAction('pakai_bahan', $p, ['bahan_baku_id' => $this->kain()->id, 'jumlah' => 2, 'keterangan' => 'Salah potong']);
        $p->update(['upah_aktual' => 40000 * 40 + 100000, 'biaya_lain_aktual' => 50000]);

        $a = $p->fresh()->analisisBiaya();
        $this->assertEqualsWithDelta($sebelum - 2 * 60000 - 100000 - 50000, $a['laba_aktual'], 1);
        $this->assertTrue($a['upah_tercatat']);
        $this->assertEquals(150 - 50.4 - 2, (float) $this->kain()->stok);
    }

    public function test_stok_masuk_opname_dan_peringatan(): void
    {
        $kain = $this->kain();
        $list = Livewire::test(ListBahanBakus::class);
        $list->callTableAction('penyesuaian', $kain, ['stok_fisik' => 20]);
        $this->assertEquals(20, (float) $kain->fresh()->stok);
        $this->assertTrue($kain->fresh()->menipis);
        $this->assertEquals(1, BahanBaku::menipis()->count());

        $list->callTableAction('stok_masuk', $kain->fresh(), ['tanggal' => now()->toDateString(), 'jumlah' => 100, 'harga_satuan' => 62000, 'perbarui_harga' => true]);
        $this->assertEquals(120, (float) $kain->fresh()->stok);
        $this->assertEquals(62000, (float) $kain->fresh()->harga_per_satuan);
        $this->assertFalse($kain->fresh()->menipis);
    }

    public function test_produk_selain_stola_dan_halaman(): void
    {
        $jubah = JenisStola::create(['kode' => 'JB-01', 'nama' => 'Jubah Pendeta', 'kategori' => 'jubah', 'satuan' => 'pcs']);
        $jubah->komposisiBahan()->create(['bahan_baku_id' => $this->kain()->id, 'jumlah' => 3.5, 'persen_susut' => 5]);
        $p = $this->pesanan();
        $p->ubahStatus('selesai');

        foreach (['/admin', '/admin/laba-aktual', '/admin/bahan-baku', '/admin/bahan-baku/'.$this->kain()->id.'/edit', '/admin/jenis-stola', "/admin/pesanan/{$p->id}/edit", '/admin/kalkulator'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/laba-aktual')->assertSee($p->nomor);
        $this->get('/admin/jenis-stola')->assertSee('Jubah Pendeta')->assertSee('Jubah/toga');
    }

    public function test_dasbor_papan_produksi_dan_kalkulator_visual(): void
    {
        $p = $this->pesanan(40);
        $p->ubahStatus('bordir');
        $this->get('/admin')->assertOk()->assertSee('css/sulo.css', false);
        Livewire::test(PapanProduksi::class)->assertSee('Papan produksi')->assertSee($p->nomor)->assertSee('Jemaat Elim');
        Livewire::test(PenjualanBulanan::class)->assertOk();
        $this->get('/admin/kalkulator')->assertOk()->assertSee('Ke mana')->assertSee('Rincian HPP');
        $w = new PenjualanBulanan;
        $r = $w->ringkasan();
        $this->assertCount(6, $r['unit']);
        $this->assertEquals(40, end($r['unit']));
        $this->assertNotNull($r['bep']);
    }
}
