<?php

namespace Tests\Feature;

use App\Filament\Resources\Pesanans\Pages\CreatePesanan;
use App\Filament\Resources\Pesanans\Pages\ListPesanans;
use App\Models\JenisStola;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\StrategiMargin;
use App\Models\User;
use Database\Seeders\ContohDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PesananTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContohDataSeeder::class);
        $this->actingAs(User::factory()->peran('admin')->create());
    }

    private function buatPesanan(): Pesanan
    {
        $p = Pesanan::create(['pelanggan_id' => Pelanggan::create(['nama' => 'Jemaat Elim'])->id, 'tanggal' => '2026-12-11', 'tanggal_kirim' => '2027-01-10', 'diskon' => 100000, 'ppn_persen' => 0]);
        $p->items()->create(['jenis_stola_id' => JenisStola::where('kode', 'ST-02')->value('id'), 'jumlah' => 40, 'hpp_per_unit' => 183334, 'harga_satuan' => 257000]);
        $p->items()->create(['jenis_stola_id' => JenisStola::where('kode', 'ST-01')->value('id'), 'jumlah' => 10, 'hpp_per_unit' => 149178, 'harga_satuan' => 209000]);
        $p->hitungUlang();

        return $p->fresh();
    }

    public function test_total_nomor_dan_laba(): void
    {
        $p = $this->buatPesanan();
        $this->assertEquals('PSN-2026-0001', $p->nomor);
        $this->assertEquals(257000 * 40 + 209000 * 10, (float) $p->subtotal);   // 12.370.000
        $this->assertEquals(12270000, (float) $p->total);
        $this->assertEquals(12270000 - (183334 * 40 + 149178 * 10), $p->laba_perkiraan);
        $this->assertEquals('Belum bayar', $p->status_bayar);
        $this->assertEquals('PSN-2026-0002', Pesanan::create(['pelanggan_id' => $p->pelanggan_id, 'tanggal' => '2026-12-12'])->nomor);
    }

    public function test_alur_status_pembayaran_dan_pdf(): void
    {
        $p = $this->buatPesanan();
        $this->get(route('pesanan.penawaran', $p))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('pesanan.invoice', $p))->assertNotFound();   // masih penawaran

        $list = Livewire::test(ListPesanans::class);
        foreach (['dikonfirmasi', 'potong', 'bordir', 'jahit', 'selesai', 'dikirim'] as $status) {
            $list->callTableAction('lanjut', $p);
            $this->assertEquals($status, $p->fresh()->status);
        }
        $this->assertNull($p->fresh()->statusBerikutnya());

        $p->update(['status' => 'jahit']);
        Livewire::test(ListPesanans::class)->callTableAction('bayar', $p, ['jumlah' => 5000000]);
        $this->assertEquals('Sebagian', $p->fresh()->status_bayar);
        Livewire::test(ListPesanans::class)->callTableAction('bayar', $p, ['jumlah' => 7270000]);
        $this->assertEquals('Lunas', $p->fresh()->status_bayar);

        $this->get(route('pesanan.invoice', $p))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertEquals('INV-'.now()->format('Y').'-0001', $p->fresh()->nomor_invoice);
        $this->assertGreaterThanOrEqual(9, $p->statusLog()->count());
    }

    public function test_form_pesanan_mengisi_harga_dari_hpp(): void
    {
        $pelanggan = Pelanggan::create(['nama' => 'Klasis Rantepao', 'jenis' => 'klasis']);
        $standar = JenisStola::where('kode', 'ST-02')->value('id');
        $strategi = StrategiMargin::where('nama', 'Markup 40%')->value('id');

        $form = Livewire::test(CreatePesanan::class)->fillForm(['pelanggan_id' => $pelanggan->id, 'tanggal' => '2026-12-11']);
        $key = array_key_first($form->get('data.items'));
        $form->set("data.items.{$key}.strategi_margin_id", $strategi)
            ->set("data.items.{$key}.jenis_stola_id", $standar)
            ->assertSet("data.items.{$key}.harga_satuan", 257000)
            ->set("data.items.{$key}.jumlah", 20)
            ->call('create')
            ->assertHasNoFormErrors();

        $p = Pesanan::firstOrFail();
        $this->assertEquals(257000 * 20, (float) $p->total);
        $this->assertEquals(183334 * 20, (float) $p->total_hpp);
    }

    public function test_halaman_terbuka(): void
    {
        $p = $this->buatPesanan();
        foreach (['/admin', '/admin/pesanan', '/admin/pesanan/create', "/admin/pesanan/{$p->id}/edit", '/admin/pelanggan', '/admin/pengaturan'] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
