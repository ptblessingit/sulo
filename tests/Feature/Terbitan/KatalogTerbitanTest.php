<?php

namespace Tests\Feature\Terbitan;

use App\Domain\Publication\Exceptions\InvalidCongregationPriceClassAssignmentException;
use App\Domain\Publication\Exceptions\PriceClassLockedException;
use App\Domain\Publication\Exceptions\PublicationCycleChangeNotAllowedException;
use App\Domain\Publication\Exceptions\PublicationEditionTransitionException;
use App\Domain\Publication\Exceptions\PublicationPriceNotFoundException;
use App\Domain\Publication\Services\CongregationPriceClassAssignmentService;
use App\Domain\Publication\Services\CongregationPriceClassResolver;
use App\Domain\Publication\Services\PreviousEditionResolver;
use App\Domain\Publication\Services\PublicationCycleGuardService;
use App\Domain\Publication\Services\PublicationEditionService;
use App\Enums\PublicationEditionStatus;
use App\Enums\PublicationPriceClass;
use App\Filament\Resources\Terbitan\KelasHargaJemaatResource;
use App\Filament\Resources\Terbitan\Pages\CreatePublication;
use App\Filament\Resources\Terbitan\Pages\CreatePublicationEdition;
use App\Filament\Resources\Terbitan\Pages\EditPublication;
use App\Filament\Resources\Terbitan\Pages\ListKelasHargaJemaat;
use App\Filament\Resources\Terbitan\Pages\ListPublicationEditions;
use App\Models\AlamatOrganisasi;
use App\Models\Organisasi;
use App\Models\Publication;
use App\Models\PublicationCongregationPriceClass;
use App\Models\PublicationEdition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class KatalogTerbitanTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Organisasi> */
    private array $org = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Wilayah 1 > Klasis Rantepao > Jemaat Elim > C.K. Elim Atas ; Klasis Makale > Jemaat Sion
        $buat = function (string $kunci, string $nama, string $jenis, ?string $induk = null) {
            $this->org[$kunci] = Organisasi::create([
                'uid' => (string) Str::uuid(), 'kode' => strtoupper($kunci), 'nama' => $nama, 'jenis' => $jenis,
                'induk_id' => $induk ? $this->org[$induk]->id : null, 'aktif' => true,
            ]);
        };
        $buat('w1', 'Wilayah 1', 'region');
        $buat('w2', 'Wilayah 2', 'region');
        $buat('rantepao', 'Klasis Rantepao', 'classis', 'w1');
        $buat('makale', 'Klasis Makale', 'classis', 'w2');
        $buat('elim', 'Jemaat Elim', 'congregation', 'rantepao');
        $buat('ck', 'C.K. Elim Atas', 'branch_congregation', 'elim');
        $buat('sion', 'Jemaat Sion', 'congregation', 'makale');
    }

    private function terbitan(array $attr = []): Publication
    {
        return Publication::create([...['code' => 'MJ', 'name' => 'Majalah Jemaat', 'cycle_type' => 'ANNUAL', 'editions_per_year' => 1], ...$attr]);
    }

    private function edisi(Publication $p, int $tahun = 2027, int $urutan = 1, array $attr = []): PublicationEdition
    {
        return PublicationEdition::create([...['publication_id' => $p->id, 'year' => $tahun, 'sequence' => $urutan, 'code' => "{$p->code}-{$tahun}-{$urutan}", 'name' => "{$p->name} {$tahun}"], ...$attr]);
    }

    private function sebagai(string $peran): User
    {
        $this->actingAs($u = User::factory()->peran($peran)->create());

        return $u;
    }

    // ---- Aturan dari SIGET ----

    public function test_siklus_tidak_bisa_diubah_setelah_ada_edisi(): void
    {
        $p = $this->terbitan();
        $guard = app(PublicationCycleGuardService::class);
        $guard->validate($p, 'PERIODIC', 4); // belum ada edisi: boleh

        $this->edisi($p);
        $guard->validate($p->fresh(), 'ANNUAL', 1); // tidak berubah: boleh
        $this->expectException(PublicationCycleChangeNotAllowedException::class);
        $guard->validate($p->fresh(), 'ANNUAL', 2);
    }

    public function test_edisi_sebelumnya(): void
    {
        $p = $this->terbitan(['cycle_type' => 'PERIODIC', 'editions_per_year' => 4]);
        $a = $this->edisi($p, 2026, 4);
        $b = $this->edisi($p, 2027, 1);
        $c = $this->edisi($p, 2027, 2);
        $this->edisi($this->terbitan(['code' => 'RH', 'name' => 'Renungan']), 2027, 1);

        $r = app(PreviousEditionResolver::class);
        $this->assertTrue($r->resolve($c)->is($b));
        $this->assertTrue($r->resolve($b)->is($a));
        $this->assertNull($r->resolve($a));
    }

    public function test_kelas_harga_hanya_untuk_jemaat_ck_tk(): void
    {
        $svc = app(CongregationPriceClassAssignmentService::class);
        $svc->assign($this->org['elim']->uid, PublicationPriceClass::City);
        $svc->assign($this->org['elim']->uid, PublicationPriceClass::Village); // menimpa, tetap satu baris
        $this->assertSame(1, PublicationCongregationPriceClass::count());
        $this->assertSame('Kelas Desa', app(CongregationPriceClassResolver::class)->label($this->org['elim']->uid));

        $this->expectException(InvalidCongregationPriceClassAssignmentException::class);
        $svc->assign($this->org['rantepao']->uid, PublicationPriceClass::City);
    }

    public function test_ck_mengikuti_jemaat_induk(): void
    {
        $svc = app(CongregationPriceClassAssignmentService::class);
        $ids = [$this->org['ck']->uid, $this->org['sion']->uid];

        $h = $svc->assignFromParent($ids);
        $this->assertSame(['ditetapkan' => 0, 'dilewati' => 0, 'tanpa_induk' => 1, 'bukan_cabang' => 1, 'terkunci' => 0], $h);

        $svc->assign($this->org['elim']->uid, PublicationPriceClass::City);
        $this->assertSame(1, $svc->assignFromParent($ids)['ditetapkan']);
        $this->assertSame(PublicationPriceClass::City, app(CongregationPriceClassResolver::class)->resolve($this->org['ck']->uid));
    }

    public function test_massal_melewati_yang_sudah_ada_kecuali_timpa(): void
    {
        $svc = app(CongregationPriceClassAssignmentService::class);
        $svc->assign($this->org['elim']->uid, PublicationPriceClass::City);
        $ids = [$this->org['elim']->uid, $this->org['sion']->uid];

        $this->assertSame(['ditetapkan' => 1, 'dilewati' => 1, 'terkunci' => 0], $svc->assignMany($ids, PublicationPriceClass::Village));
        $this->assertSame(PublicationPriceClass::City, $this->org['elim']->kelasHarga()->first()->price_class);

        $svc->assignMany($ids, PublicationPriceClass::Village, timpa: true);
        $this->assertSame(PublicationPriceClass::Village, $this->org['elim']->kelasHarga()->first()->price_class);
    }

    public function test_harga_untuk_jemaat_dan_harga_kosong_menghapus(): void
    {
        $e = $this->edisi($this->terbitan());
        $svc = app(PublicationEditionService::class);
        $svc->simpanHarga($e, ['CITY' => 60000, 'VILLAGE' => 45000]);
        app(CongregationPriceClassAssignmentService::class)->assign($this->org['sion']->uid, PublicationPriceClass::Village);

        $this->assertSame(['kelas' => PublicationPriceClass::Village, 'harga' => 45000],
            app(CongregationPriceClassResolver::class)->hargaUntuk($this->org['sion']->uid, $e->fresh()));

        $svc->simpanHarga($e, ['CITY' => 65000, 'VILLAGE' => '']);
        $e = $e->fresh();
        $this->assertSame(65000, $e->harga(PublicationPriceClass::City));
        $this->assertNull($e->harga(PublicationPriceClass::Village));

        $this->expectException(PublicationPriceNotFoundException::class);
        app(CongregationPriceClassResolver::class)->hargaUntuk($this->org['sion']->uid, $e);
    }

    // ---- Tambahan SULO: status pemesanan ----

    public function test_buka_pemesanan_butuh_harga_lengkap_lalu_tutup_dan_buka_lagi(): void
    {
        $e = $this->edisi($this->terbitan());
        $svc = app(PublicationEditionService::class);

        try {
            $svc->bukaPemesanan($e);
            $this->fail('Harga belum ada, seharusnya ditolak.');
        } catch (PublicationEditionTransitionException $ex) {
            $this->assertStringContainsString('harga', strtolower($ex->getMessage()));
        }

        $svc->simpanHarga($e, ['CITY' => 60000, 'VILLAGE' => 45000]);
        $svc->bukaPemesanan($e->fresh());
        $this->assertSame(PublicationEditionStatus::OpenForOrder, $e->fresh()->status);

        $svc->tutupPemesanan($e->fresh());
        $svc->bukaPemesanan($e->fresh());
        $svc->batalkan($e->fresh());
        $this->assertSame(PublicationEditionStatus::Cancelled, $e->fresh()->status);

        $this->expectException(PublicationEditionTransitionException::class);
        $svc->bukaPemesanan($e->fresh());
    }

    // ---- Layar ----

    public function test_membuat_terbitan_dan_edisi_dari_layar(): void
    {
        $this->sebagai('petugas_pesanan');

        Livewire::test(CreatePublication::class)
            ->fillForm(['name' => 'Majalah Jemaat', 'code' => 'mj', 'cycle_type' => 'ANNUAL', 'editions_per_year' => 1])
            ->call('create')->assertHasNoFormErrors();
        $p = Publication::firstOrFail();
        $this->assertSame('MJ', $p->code);

        Livewire::test(CreatePublicationEdition::class)
            ->fillForm(['publication_id' => $p->id, 'year' => 2027, 'sequence' => 1, 'code' => 'mj-2027', 'name' => 'Majalah Jemaat 2027'])
            ->call('create')->assertHasNoFormErrors();
        $e = PublicationEdition::firstOrFail();
        $this->assertSame(['MJ-2027', PublicationEditionStatus::Draft], [$e->code, $e->status]);

        // Urutan dan kode yang sama ditolak.
        Livewire::test(CreatePublicationEdition::class)
            ->fillForm(['publication_id' => $p->id, 'year' => 2027, 'sequence' => 1, 'code' => 'MJ-2027', 'name' => 'Lagi', 'period_start' => '2027-02-01', 'period_end' => '2027-01-01'])
            ->call('create')->assertHasFormErrors(['sequence' => 'unique', 'code' => 'unique', 'period_end']);

        // Siklus terkunci setelah ada edisi.
        Livewire::test(EditPublication::class, ['record' => $p->getRouteKey()])
            ->fillForm(['editions_per_year' => 2])->call('save')->assertHasFormErrors(['editions_per_year']);
    }

    public function test_harga_dan_buka_pemesanan_dari_daftar_edisi(): void
    {
        $e = $this->edisi($this->terbitan());

        $this->sebagai('petugas_pesanan'); // boleh buka pemesanan, tidak boleh mengatur harga
        Livewire::test(ListPublicationEditions::class)
            ->assertTableActionHidden('harga', $e)
            ->callTableAction('buka', $e)->assertNotified('Tidak dapat diproses');

        $this->sebagai('keuangan');
        Livewire::test(ListPublicationEditions::class)
            ->assertTableActionHidden('buka', $e)
            ->callTableAction('harga', $e, ['CITY' => 60000, 'VILLAGE' => 45000])
            ->assertNotified('Harga edisi berhasil disimpan');

        $this->sebagai('petugas_pesanan');
        Livewire::test(ListPublicationEditions::class)->callTableAction('buka', $e)->assertHasNoTableActionErrors();
        $this->assertSame(PublicationEditionStatus::OpenForOrder, $e->fresh()->status);
    }

    public function test_kunci_kelas_harga_per_klasis_buka_dengan_alasan_dan_riwayat(): void
    {
        $svc = app(CongregationPriceClassAssignmentService::class);
        $petugas = $this->sebagai('petugas_terbitan');
        $svc->assign($this->org['elim']->uid, PublicationPriceClass::City);

        // Kunci klasis Rantepao: Elim terkunci, C.K. belum berkelas jadi tidak ikut.
        $lw = Livewire::test(ListKelasHargaJemaat::class)->filterTable('memesan', false)
            ->assertActionHidden('kunci_klasis')
            ->filterTable('klasis', $this->org['rantepao']->id)
            ->assertActionVisible('kunci_klasis')
            ->mountAction('kunci_klasis')->assertMountedActionModalSee(['1 kelas harga akan dikunci', '1 dari 2 belum diklasifikasi'])
            ->callMountedAction()->assertNotified();
        $this->assertTrue($this->org['elim']->kelasHarga()->first()->terkunci());
        $this->assertSame((string) $petugas->id, $this->org['elim']->kelasHarga()->first()->locked_by);

        // Terkunci: klik dan massal tidak mengubah, tampil gembok.
        $lw->call('setKelas', $this->org['elim']->uid, 'VILLAGE')->assertNotified('Kelas harga terkunci')
            ->assertDontSeeHtml("setKelas('{$this->org['elim']->uid}', 'CITY')");
        $this->assertSame(['ditetapkan' => 0, 'dilewati' => 0, 'terkunci' => 1], $svc->assignMany([$this->org['elim']->uid], PublicationPriceClass::Village, timpa: true));
        $this->assertSame(PublicationPriceClass::City, $this->org['elim']->kelasHarga()->first()->price_class);
        $this->expectsLockedException(fn () => $svc->clear($this->org['elim']->uid));

        // Petugas Terbitan tidak bisa membuka kunci.
        $this->assertFalse(KelasHargaJemaatResource::bolehBukaKunci());
        $lw->assertDontSeeHtml('Buka kunci kelas harga');

        // Keuangan membuka dengan alasan; alasan wajib.
        $this->sebagai('keuangan');
        Livewire::test(ListKelasHargaJemaat::class)->filterTable('memesan', false)
            ->assertTableActionVisible('buka', $this->org['elim'])
            ->callTableAction('buka', $this->org['elim'], ['alasan' => ''])->assertHasTableActionErrors(['alasan' => 'required'])->unmountAction()
            ->callTableAction('buka', $this->org['elim'], ['alasan' => 'Salah klasifikasi'])->assertHasNoTableActionErrors()
            ->call('setKelas', $this->org['elim']->uid, 'VILLAGE');
        $this->assertSame(PublicationPriceClass::Village, $this->org['elim']->kelasHarga()->first()->price_class);

        $riwayat = $svc->riwayat($this->org['elim']->uid)->map(fn ($l) => $l->keterangan())->all();
        $this->assertSame(['Kota → Desa', 'Kunci dibuka', 'Dikunci (Kota)', 'kosong → Kota'], $riwayat);
        $this->assertSame('Salah klasifikasi', $svc->riwayat($this->org['elim']->uid)[1]->reason);

        Livewire::test(ListKelasHargaJemaat::class)->filterTable('memesan', false)
            ->mountTableAction('riwayat', $this->org['elim'])->assertMountedActionModalSee(['Salah klasifikasi', 'Kota → Desa']);
    }

    private function expectsLockedException(\Closure $f): void
    {
        try {
            $f();
            $this->fail('Seharusnya ditolak karena terkunci.');
        } catch (PriceClassLockedException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_alamat_kirim_diisi_dari_kelas_harga(): void
    {
        $this->sebagai('petugas_terbitan');
        AlamatOrganisasi::create(['organisasi_id' => $this->org['elim']->id, 'alamat' => 'Jl. Elim 1', 'sumber' => 'SIGET_LAMA']);

        $lw = Livewire::test(ListKelasHargaJemaat::class)->filterTable('memesan', false)
            ->assertSee('Jl. Elim 1')->assertSee('Belum ada alamat')
            ->filterTable('alamat', 'belum')->assertCanSeeTableRecords([$this->org['ck'], $this->org['sion']])->assertCanNotSeeTableRecords([$this->org['elim']]);

        // C.K.: petunjuk menampilkan alamat Jemaat induk.
        $lw->mountTableAction('alamat', $this->org['ck'])->assertMountedActionModalSee('Alamat Jemaat induk (Jemaat Elim): Jl. Elim 1')
            ->callMountedTableAction(['alamat' => ''])->assertHasTableActionErrors(['alamat' => 'required'])->unmountAction()
            ->callTableAction('alamat', $this->org['ck'], ['nama_penerima' => 'Majelis C.K.', 'telepon' => '0812', 'alamat' => 'Dusun Ck', 'kabupaten' => 'Toraja Utara'])
            ->assertHasNoTableActionErrors()->assertNotified();
        $a = $this->org['ck']->alamat()->first();
        $this->assertSame(['Dusun Ck', 'Majelis C.K.', '0812', 'Toraja Utara', 'SULO'], [$a->alamat, $a->nama_penerima, $a->telepon, $a->kabupaten, $a->sumber]);

        // Ubah alamat yang ada: isian awal dari alamat sekarang.
        $this->assertSame('Jl. Elim 1', KelasHargaJemaatResource::isiAwalAlamat($this->org['elim']->fresh('alamat'))['alamat']);
        // Belum ada alamat: diisi dari kontak formulir pesanan terakhir.
        $this->edisi($this->terbitan())->orders()->create(['organization_id' => $this->org['sion']->uid, 'quantity' => 3,
            'metadata' => ['public_order' => ['contact_name' => 'Pak Sion', 'contact_phone' => '0813', 'delivery_address' => 'Jl. Sion']]]);
        $this->assertSame(['nama_penerima' => 'Pak Sion', 'telepon' => '0813', 'alamat' => 'Jl. Sion'], KelasHargaJemaatResource::isiAwalAlamat($this->org['sion']->fresh('alamat')));
    }

    public function test_kelas_harga_saringan_wilayah_klasis_di_atas_tabel(): void
    {
        $this->sebagai('keuangan');
        app(CongregationPriceClassAssignmentService::class)->assign($this->org['elim']->uid, PublicationPriceClass::City);

        // Tanpa wilayah: klasis dikelompokkan per wilayah. Dengan wilayah: hanya klasis di wilayah itu.
        $this->assertSame(['Wilayah 1' => [$this->org['rantepao']->id => 'Klasis Rantepao'], 'Wilayah 2' => [$this->org['makale']->id => 'Klasis Makale']],
            KelasHargaJemaatResource::pilihanKlasis(null));
        $this->assertSame([$this->org['makale']->id => 'Klasis Makale'], KelasHargaJemaatResource::pilihanKlasis($this->org['w2']->id));

        $lw = Livewire::test(ListKelasHargaJemaat::class)->filterTable('memesan', false)
            ->assertSeeHtml('Semua wilayah')->assertSeeHtml('Semua klasis')
            ->filterTable('klasis', $this->org['rantepao']->id)
            ->assertSee('di Klasis Rantepao sesuai saringan');
        $this->assertSame(['total' => 2, 'kota' => 1, 'desa' => 0, 'belum' => 1, 'terkunci' => 0, 'tanpa_alamat' => 2, 'lingkup' => 'Klasis Rantepao'], $lw->instance()->hitung());

        // Pindah ke wilayah lain: klasis Rantepao dilepas agar tabel tidak kosong tanpa sebab.
        $lw->set('tableFilters.wilayah.value', (string) $this->org['w2']->id)
            ->assertSet('tableFilters.klasis.value', null)
            ->assertCanSeeTableRecords([$this->org['sion']])
            ->assertCanNotSeeTableRecords([$this->org['elim'], $this->org['ck']]);
        $this->assertSame(1, $lw->instance()->hitung()['belum']);
    }

    public function test_kelas_harga_dari_layar_dengan_filter_klasis(): void
    {
        $this->sebagai('keuangan');
        Livewire::test(ListKelasHargaJemaat::class)
            // Bawaannya hanya yang memesan tahun berjalan; di sini belum ada pesanan.
            ->assertCountTableRecords(0)
            ->filterTable('memesan', false)
            ->assertCanSeeTableRecords([$this->org['elim'], $this->org['ck'], $this->org['sion']])
            ->assertCanNotSeeTableRecords([$this->org['rantepao'], $this->org['w1']])
            ->filterTable('klasis', $this->org['rantepao']->id)
            ->assertCanSeeTableRecords([$this->org['elim'], $this->org['ck']])
            ->assertCanNotSeeTableRecords([$this->org['sion']])
            ->call('setKelas', $this->org['elim']->uid, 'CITY')
            ->assertSeeHtml('aria-pressed="true" wire:click="setKelas(\''.$this->org['elim']->uid.'\', \'CITY\')"')
            ->callTableBulkAction('ikut_induk', [$this->org['ck']], ['timpa' => false]);

        $this->assertSame(PublicationPriceClass::City, $this->org['ck']->kelasHarga()->first()->price_class);

        Livewire::test(ListKelasHargaJemaat::class)->filterTable('memesan', false)
            ->filterTable('wilayah', $this->org['w2']->id)
            ->assertCanSeeTableRecords([$this->org['sion']])
            ->assertCanNotSeeTableRecords([$this->org['elim'], $this->org['ck']])
            ->filterTable('wilayah', null)->set('activeTab', 'belum')
            ->assertCanSeeTableRecords([$this->org['sion']])
            ->assertCanNotSeeTableRecords([$this->org['elim']])
            ->set('activeTab', 'kota')->assertCanSeeTableRecords([$this->org['elim'], $this->org['ck']])->assertCanNotSeeTableRecords([$this->org['sion']])
            ->call('setKelas', $this->org['elim']->uid, 'CITY'); // klik lagi: dikosongkan

        $this->assertNull($this->org['elim']->kelasHarga()->first());
    }

    public function test_izin_layar_terbitan(): void
    {
        $e = $this->edisi($this->terbitan());

        $this->sebagai('pembaca');
        $this->get('/admin/terbitan')->assertOk();
        $this->get('/admin/edisi-terbitan')->assertOk();
        $this->get('/admin/kelas-harga-jemaat')->assertOk();
        $this->get('/admin/terbitan/create')->assertForbidden();
        Livewire::test(ListKelasHargaJemaat::class)->assertDontSeeHtml('wire:click="setKelas(')
            ->call('setKelas', $this->org['elim']->uid, 'CITY')->assertForbidden();
        $this->assertNull($this->org['elim']->kelasHarga()->first());
        Livewire::test(ListPublicationEditions::class)->assertTableActionHidden('harga', $e)->assertTableActionHidden('buka', $e);

        $this->sebagai('petugas_produksi'); // tidak punya izin melihat terbitan? produksi punya pesanan.lihat
        $this->get('/admin/terbitan')->assertOk();

        $this->actingAs(User::factory()->create());
        $this->get('/admin/terbitan')->assertForbidden();
    }

    public function test_migrasi_menambah_izin_harga_ke_peran_lama(): void
    {
        $this->assertTrue(User::factory()->peran('pimpinan')->create()->can('harga_terbitan.kelola'));
        $this->assertTrue(User::factory()->peran('keuangan')->create()->can('harga_terbitan.kelola'));
        $this->assertFalse(User::factory()->peran('petugas_pesanan')->create()->can('harga_terbitan.kelola'));
    }
}
