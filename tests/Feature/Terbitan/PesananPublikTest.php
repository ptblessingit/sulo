<?php

namespace Tests\Feature\Terbitan;

use App\Enums\PublicationOrderBatchStatus;
use App\Models\Organisasi;
use App\Models\Publication;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\PublicationOrderBatch;
use App\Models\PublicationOrderChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PesananPublikTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Organisasi> */
    private array $org = [];

    private PublicationEdition $mj;

    private PublicationEdition $rh;

    protected function setUp(): void
    {
        parent::setUp();
        config(['terbitan.pesanan_publik.aktif' => true]);

        $buat = function (string $k, string $nama, string $jenis, ?string $induk = null, bool $aktif = true) {
            $this->org[$k] = Organisasi::create(['uid' => (string) Str::uuid(), 'nama' => $nama, 'jenis' => $jenis, 'induk_id' => $induk ? $this->org[$induk]->id : null, 'aktif' => $aktif]);
        };
        $buat('w', 'Wilayah 2 Rantepao', 'region');
        $buat('k', 'Klasis Rantepao', 'classis', 'w');
        $buat('elim', 'Jemaat Elim', 'congregation', 'k');
        $buat('ck', 'C.K. Elim Atas', 'branch_congregation', 'elim');
        $buat('tutup', 'Jemaat Lama', 'congregation', 'k', false);
        $buat('yatim', 'Jemaat Tanpa Klasis', 'congregation');

        $pMj = Publication::create(['code' => 'MJ', 'name' => 'Membangun Jemaat', 'cycle_type' => 'ANNUAL']);
        $pRh = Publication::create(['code' => 'RH', 'name' => 'ReHaT', 'cycle_type' => 'PERIODIC', 'editions_per_year' => 3, 'carry_forward_orders' => true]);
        $this->mj = PublicationEdition::create(['publication_id' => $pMj->id, 'year' => 2027, 'sequence' => 1, 'code' => 'MJ-2027', 'name' => 'Membangun Jemaat Edisi 2027', 'status' => 'OPEN_FOR_ORDER']);
        $this->rh = PublicationEdition::create(['publication_id' => $pRh->id, 'year' => 2027, 'sequence' => 1, 'code' => 'RH-2027-01', 'name' => 'ReHaT Januari–April 2027', 'status' => 'OPEN_FOR_ORDER']);
    }

    private function kirim(Organisasi $o, array $isi = [])
    {
        return $this->post('/pesan-terbitan', [
            'klasis_id' => $this->org['k']->uid,
            'organization_id' => $o->uid,
            'contact_name' => 'Yohana Pemesan',
            'contact_phone' => '0812 0000 0001',
            'delivery_address' => 'Pastori Jemaat Elim, Rantepao',
            'mj_quantity' => 12,
            'rh_quantity' => 5,
            'confirmation' => '1',
            ...$isi,
        ]);
    }

    public function test_formulir_mati_bila_belum_dinyalakan(): void
    {
        config(['terbitan.pesanan_publik.aktif' => false]);

        $this->get('/pesan-terbitan')->assertNotFound();
        $this->kirim($this->org['elim'])->assertNotFound();
    }

    public function test_daftar_tempat_hanya_yang_aktif_dan_jelas_klasisnya(): void
    {
        $r = $this->get('/pesan-terbitan')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Jemaat Elim')->assertSee('C.K. Elim Atas')
            ->assertDontSee('Jemaat Lama')->assertDontSee('Jemaat Tanpa Klasis');

        $this->get('/pesan-terbitan?jemaat='.$this->org['tutup']->uid)->assertNotFound();
        $this->assertStringContainsString('Membangun Jemaat Edisi 2027', $r->getContent());
    }

    public function test_pesanan_baru_tercatat_dengan_batch_klasis_dan_bukti(): void
    {
        $this->kirim($this->org['ck'])
            ->assertRedirect('/pesan-terbitan?jemaat='.$this->org['ck']->uid)
            ->assertSessionHas('pesanan_publik_bukti', fn ($b) => str_starts_with($b['number'], 'PSN-') && count($b['items']) === 2);

        $mj = PublicationEditionOrder::where('publication_edition_id', $this->mj->id)->where('organization_id', $this->org['ck']->uid)->firstOrFail();
        $this->assertSame(12, $mj->quantity);
        $this->assertSame('0812 0000 0001', $mj->metadata['public_order']['contact_phone']);
        $this->assertSame('PUBLIC_ORDER_FORM', PublicationOrderChange::where('publication_edition_order_id', $mj->id)->value('source'));
        // C.K. masuk ke batch Klasis induk Jemaatnya.
        $this->assertTrue(PublicationOrderBatch::where('publication_edition_id', $this->mj->id)->where('klasis_organization_id', $this->org['k']->uid)->exists());
        $this->assertSame(5, PublicationEditionOrder::where('publication_edition_id', $this->rh->id)->value('quantity'));
    }

    public function test_pesanan_yang_sudah_ada_tidak_bisa_ditimpa_dan_data_pribadi_tidak_tampil(): void
    {
        $this->kirim($this->org['elim'], ['rh_quantity' => 0]);

        $this->kirim($this->org['elim'], ['mj_quantity' => 99, 'rh_quantity' => 0])->assertSessionHasErrors('order');
        $this->assertSame(12, PublicationEditionOrder::where('publication_edition_id', $this->mj->id)->value('quantity'));

        // RH masih boleh dipesan; bagi pengunjung lain nomor HP dan alamat tidak pernah tampil.
        $this->flushSession();
        $this->get('/pesan-terbitan?jemaat='.$this->org['elim']->uid)->assertOk()
            ->assertSee('Sudah dipesan')->assertSee('Yohana Pemesan')->assertSee('rh_quantity', false)
            ->assertDontSee('0812 0000 0001')->assertDontSee('Pastori Jemaat Elim');

        $this->kirim($this->org['elim'], ['mj_quantity' => 0, 'rh_quantity' => 7])->assertSessionDoesntHaveErrors();
        $this->assertSame(7, PublicationEditionOrder::where('publication_edition_id', $this->rh->id)->value('quantity'));
    }

    public function test_edisi_ditutup_atau_batch_terkunci_menolak_pesanan(): void
    {
        $this->mj->update(['status' => 'ORDER_CLOSED']);
        $this->kirim($this->org['elim'], ['rh_quantity' => 0])->assertSessionHasErrors('order');

        PublicationOrderBatch::create(['publication_edition_id' => $this->rh->id, 'klasis_organization_id' => $this->org['k']->uid, 'status' => PublicationOrderBatchStatus::Locked]);
        $this->kirim($this->org['elim'], ['mj_quantity' => 0])->assertSessionHasErrors('order');

        $this->assertSame(0, PublicationEditionOrder::count());
        $this->get('/pesan-terbitan?jemaat='.$this->org['elim']->uid)->assertSee('Pemesanan ditutup');
    }

    public function test_isian_wajib_dan_jebakan_bot(): void
    {
        $this->kirim($this->org['elim'], ['contact_phone' => 'abc'])->assertSessionHasErrors('contact_phone');
        $this->kirim($this->org['elim'], ['website' => 'http://spam'])->assertSessionHasErrors('website');
        $this->kirim($this->org['elim'], ['mj_quantity' => 0, 'rh_quantity' => 0])->assertSessionHasErrors('order');
        $this->kirim($this->org['elim'], ['klasis_id' => (string) Str::uuid()])->assertNotFound();
        $this->assertSame(0, PublicationEditionOrder::count());
    }

    public function test_tautan_lama_per_jemaat_dari_siget_diarahkan_ke_formulir(): void
    {
        $this->get('/pesan-terbitan/'.Str::uuid().'?signature=abc')->assertRedirect('/pesan-terbitan');
    }

    public function test_tautan_pesanan_tampil_di_aplikasi_untuk_dibagikan(): void
    {
        $this->actingAs(User::factory()->peran('petugas_terbitan')->create());

        $this->get('/admin')->assertOk()->assertSee('Tautan pemesanan untuk jemaat')->assertSee(route('pesan-terbitan.show'))
            ->assertSee('Menerima pesanan')->assertSee('Bagikan ke WhatsApp')->assertSee('https://wa.me/?text=', false);
        $this->get('/admin/pesanan-jemaat')->assertOk()->assertSee('Tautan pemesanan untuk jemaat');

        $this->mj->update(['status' => 'ORDER_CLOSED']);
        $this->rh->update(['status' => 'ORDER_CLOSED']);
        $this->get('/admin')->assertSee('Edisi belum dibuka');
        config(['terbitan.pesanan_publik.aktif' => false]);
        $this->get('/admin')->assertSee('Formulir dimatikan');
    }
}
