<?php

namespace Tests\Feature;

use App\Filament\Resources\BahanBakus\Pages\ListBahanBakus;
use App\Filament\Resources\Pesanans\Pages\ListPesanans;
use App\Filament\Widgets\HppChart;
use App\Filament\Widgets\PapanProduksi;
use App\Filament\Widgets\PenjualanBulanan;
use App\Filament\Widgets\RingkasanStats;
use App\Models\BahanBaku;
use App\Models\JenisStola;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\User;
use Database\Seeders\ContohDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Siapa boleh melakukan apa pada pesanan stola dan stok bahan. */
class PesananIzinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContohDataSeeder::class);
    }

    private function pesanan(string $status = 'penawaran'): Pesanan
    {
        $p = Pesanan::create(['pelanggan_id' => Pelanggan::create(['nama' => 'Jemaat Elim'])->id, 'tanggal' => '2026-12-11']);
        $p->items()->create(['jenis_stola_id' => JenisStola::where('kode', 'ST-02')->value('id'), 'jumlah' => 2, 'hpp_per_unit' => 183334, 'harga_satuan' => 257000]);
        $p->hitungUlang();
        if ($status !== 'penawaran') {
            $p->update(['status' => $status]);
        }

        return $p->fresh();
    }

    private function sebagai(string ...$peran): void
    {
        $this->actingAs(User::factory()->peran(...$peran)->create());
    }

    public function test_petugas_pesanan_mengonfirmasi_tapi_tidak_memproduksi_atau_membatalkan(): void
    {
        $this->sebagai('petugas_pesanan');
        $baru = $this->pesanan();
        $dikonfirmasi = $this->pesanan('dikonfirmasi');

        $this->get('/admin/pesanan/create')->assertOk();
        Livewire::test(ListPesanans::class)
            ->assertTableActionVisible('lanjut', $baru)
            ->assertTableActionHidden('lanjut', $dikonfirmasi)
            ->assertTableActionHidden('batal', $baru)
            ->assertTableActionHidden('bayar', $baru)
            ->callTableAction('lanjut', $baru);
        $this->assertSame('dikonfirmasi', $baru->fresh()->status);
    }

    public function test_petugas_produksi_memajukan_produksi_tapi_tidak_mengonfirmasi_atau_mengubah_pesanan(): void
    {
        $this->sebagai('petugas_produksi');
        $baru = $this->pesanan();
        $p = $this->pesanan('dikonfirmasi');

        $this->get('/admin/pesanan')->assertOk();
        $this->get('/admin/pesanan/create')->assertForbidden();
        $list = Livewire::test(ListPesanans::class)->assertTableActionHidden('lanjut', $baru);
        foreach (['potong', 'bordir', 'jahit', 'selesai'] as $status) {
            $list->callTableAction('lanjut', $p);
            $this->assertSame($status, $p->fresh()->status);
        }
        // Menyerahkan ke pelanggan adalah tugas pengiriman.
        $list->assertTableActionHidden('lanjut', $p->fresh());
    }

    public function test_petugas_pengiriman_menandai_dikirim(): void
    {
        $this->sebagai('petugas_pengiriman');
        $p = $this->pesanan('selesai');

        Livewire::test(ListPesanans::class)->callTableAction('lanjut', $p);
        $this->assertSame('dikirim', $p->fresh()->status);
        $this->get('/admin/bahan-baku')->assertForbidden();
    }

    public function test_keuangan_mencatat_pembayaran_dan_invoice(): void
    {
        $this->sebagai('keuangan');
        $p = $this->pesanan('dikonfirmasi');

        Livewire::test(ListPesanans::class)
            ->assertTableActionHidden('lanjut', $p)
            ->callTableAction('bayar', $p, ['jumlah' => 100000]);
        $this->assertEquals(100000, (float) $p->fresh()->dibayar);
        $this->get(route('pesanan.invoice', $p))->assertOk();
    }

    public function test_hanya_pimpinan_dan_admin_membatalkan(): void
    {
        $p = $this->pesanan('dikonfirmasi');

        $this->sebagai('petugas_pesanan');
        Livewire::test(ListPesanans::class)->assertTableActionHidden('batal', $p);

        $this->sebagai('pimpinan');
        Livewire::test(ListPesanans::class)->callTableAction('batal', $p, ['catatan' => 'Dibatalkan jemaat']);
        $this->assertSame('dibatalkan', $p->fresh()->status);
    }

    public function test_petugas_pengiriman_tidak_bisa_membuka_invoice(): void
    {
        $this->sebagai('petugas_pengiriman');
        $this->get(route('pesanan.invoice', $this->pesanan('dikonfirmasi')))->assertForbidden();
    }

    public function test_stok_masuk_hanya_untuk_yang_berizin(): void
    {
        $bahan = BahanBaku::where('lacak_stok', true)->firstOrFail();

        $this->sebagai('pembaca');
        Livewire::test(ListBahanBakus::class)->assertTableActionHidden('stok_masuk', $bahan);

        $this->sebagai('petugas_produksi');
        $stok = (float) $bahan->stok;
        Livewire::test(ListBahanBakus::class)
            ->callTableAction('stok_masuk', $bahan, ['tanggal' => '2026-12-16', 'jumlah' => 5, 'harga_satuan' => (float) $bahan->harga_per_satuan, 'perbarui_harga' => false]);
        $this->assertEquals($stok + 5, (float) $bahan->fresh()->stok);
    }

    public function test_dasbor_menyesuaikan_peran(): void
    {
        $widgetHpp = [RingkasanStats::class, HppChart::class, PenjualanBulanan::class];

        $this->sebagai('petugas_pengiriman');
        $this->get('/admin')->assertOk();
        foreach ($widgetHpp as $w) {
            $this->assertFalse($w::canView(), $w);
        }
        $this->assertTrue(PapanProduksi::canView());

        $this->sebagai('admin');
        foreach ($widgetHpp as $w) {
            $this->assertTrue($w::canView(), $w);
        }
    }
}
