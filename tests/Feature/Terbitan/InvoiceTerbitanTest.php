<?php

namespace Tests\Feature\Terbitan;

use App\Domain\Publication\Exceptions\PublicationOrderBatchLockedException;
use App\Domain\Publication\Services\BatchKlasisService;
use App\Domain\Publication\Services\BulkOrderEntryService;
use App\Domain\Publication\Services\CongregationPriceClassAssignmentService;
use App\Domain\Publication\Services\InvoiceTerbitanService;
use App\Domain\Publication\Services\PublicationOrderBatchService;
use App\Domain\Publication\Services\TagihanJemaatService;
use App\Enums\PublicationOrderBatchStatus as St;
use App\Enums\PublicationPriceClass;
use App\Filament\Pages\TagihanJemaat;
use App\Filament\Pages\TagihanTerbitan;
use App\Filament\Resources\Terbitan\KelasHargaJemaatResource;
use App\Filament\Resources\Terbitan\Pages\ListKelasHargaJemaat;
use App\Http\Controllers\InvoiceTerbitanController;
use App\Models\InvoiceTerbitan;
use App\Models\Organisasi;
use App\Models\Pengaturan;
use App\Models\Publication;
use App\Models\PublicationEdition;
use App\Models\PublicationOrderBatch;
use App\Models\User;
use App\Support\InvoiceDotMatrix;
use App\Support\Terbilang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceTerbitanTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Organisasi> */
    private array $org = [];

    private PublicationEdition $mj;

    private PublicationEdition $rh;

    private PublicationOrderBatch $bMj;

    private PublicationOrderBatch $bRh;

    protected function setUp(): void
    {
        parent::setUp();
        $buat = function (string $k, string $nama, string $jenis, ?string $induk = null) {
            $this->org[$k] = Organisasi::create(['uid' => (string) Str::uuid(), 'nama' => $nama, 'jenis' => $jenis, 'induk_id' => $induk ? $this->org[$induk]->id : null, 'aktif' => true]);
        };
        $buat('w', 'Wilayah 4 Makassar - Jawa', 'region');
        $buat('k', 'Klasis Makassar', 'classis', 'w');
        $buat('elim', 'Jemaat Elim', 'congregation', 'k');
        $buat('ck', 'C.K. Elim Atas', 'branch_congregation', 'elim');
        $buat('sion', 'Jemaat Sion', 'congregation', 'k');

        $pMj = Publication::create(['code' => 'MJ', 'name' => 'Membangun Jemaat', 'cycle_type' => 'ANNUAL']);
        $pRh = Publication::create(['code' => 'RH', 'name' => 'ReHaT', 'cycle_type' => 'PERIODIC', 'editions_per_year' => 3]);
        $this->mj = PublicationEdition::create(['publication_id' => $pMj->id, 'year' => 2027, 'sequence' => 1, 'code' => 'MJ-2027', 'name' => 'Edisi 2027', 'status' => 'OPEN_FOR_ORDER']);
        $this->rh = PublicationEdition::create(['publication_id' => $pRh->id, 'year' => 2027, 'sequence' => 1, 'code' => 'RH-2027-01', 'name' => 'Edisi I Januari–April', 'status' => 'OPEN_FOR_ORDER']);
        foreach ([[$this->mj, 45000, 40000], [$this->rh, 15000, 12500]] as [$e, $kota, $desa]) {
            $e->prices()->create(['price_class' => 'CITY', 'unit_price' => $kota]);
            $e->prices()->create(['price_class' => 'VILLAGE', 'unit_price' => $desa]);
        }
        $k = $this->org['k']->uid;
        $this->bMj = app(PublicationOrderBatchService::class)->getOrCreate($this->mj, $k);
        $this->bRh = app(PublicationOrderBatchService::class)->getOrCreate($this->rh, $k);
        $bulk = app(BulkOrderEntryService::class);
        $bulk->save($this->mj, [$this->org['elim']->uid => 20, $this->org['ck']->uid => 4, $this->org['sion']->uid => 10], $k);
        $bulk->save($this->rh, [$this->org['elim']->uid => 12], $k);
        // Nomor HP dari formulir publik/pemulihan disimpan di metadata pesanan.
        $o = $this->mj->orders()->where('organization_id', $this->org['elim']->uid)->first();
        $o->update(['metadata' => ['public_order' => ['contact_phone' => '0812 3456 789']]]);
    }

    private function kelas(): void
    {
        $a = app(CongregationPriceClassAssignmentService::class);
        $a->assign($this->org['elim']->uid, PublicationPriceClass::City);
        $a->assign($this->org['ck']->uid, PublicationPriceClass::Village);
        $a->assign($this->org['sion']->uid, PublicationPriceClass::City);
    }

    private function kunciSemua(): void
    {
        $this->kelas();
        app(BatchKlasisService::class)->kunci($this->bMj, null);
        app(BatchKlasisService::class)->kunci($this->bRh, null);
    }

    public function test_kunci_butuh_kelas_harga_lalu_membekukan_harga(): void
    {
        try {
            app(BatchKlasisService::class)->kunci($this->bMj, null);
            $this->fail('Seharusnya ditolak');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Belum punya kelas harga: C.K. Elim Atas, Jemaat Elim, Jemaat Sion', $e->errors()['batch'][0]);
        }

        $this->kelas();
        app(BatchKlasisService::class)->verifikasi($this->bMj, '1');
        app(BatchKlasisService::class)->kunci($this->bMj, '1');
        $this->assertSame(St::Locked, $this->bMj->fresh()->status);
        $ck = $this->mj->orders()->where('organization_id', $this->org['ck']->uid)->first();
        $this->assertSame(['VILLAGE', 40000, 160000], [$ck->price_class_snapshot->value, $ck->unit_price_snapshot, $ck->subtotal]);
        // Kelas harga yang dipakai ikut terkunci otomatis.
        $kh = $this->org['ck']->kelasHarga()->first();
        $this->assertSame([true, 'BATCH'], [$kh->terkunci(), $kh->lock_source]);

        // Setelah dikunci, harga edisi berubah pun snapshot tetap; pesanan tidak bisa diubah.
        $this->mj->prices()->where('price_class', 'VILLAGE')->update(['unit_price' => 99999]);
        $this->assertSame(40000, $ck->fresh()->unit_price_snapshot);
        $this->expectException(PublicationOrderBatchLockedException::class);
        app(BulkOrderEntryService::class)->save($this->mj, [$this->org['ck']->uid => 9], $this->org['k']->uid);
    }

    public function test_invoice_per_edisi_dan_gabungan_tanpa_tagihan_ganda(): void
    {
        $this->kunciSemua();
        $layanan = app(InvoiceTerbitanService::class);

        $perEdisi = $layanan->terbitkan($this->org['k']->uid, [$this->mj->id], false, '1');
        $this->assertCount(3, $perEdisi);
        $this->assertSame(['SL-INV-2027-000001', 'SL-INV-2027-000002', 'SL-INV-2027-000003'], collect($perEdisi)->pluck('nomor')->all());
        $elim = collect($perEdisi)->firstWhere('penerima_nama', 'Jemaat Elim');
        $this->assertSame([900000, 'CITY', '0812 3456 789'], [$elim->total, $elim->kelas_harga, $elim->kontak_telepon]);
        $this->assertSame(today()->addDays(30)->toDateString(), $elim->jatuh_tempo->toDateString());

        // MJ sudah ditagih; gabungan MJ + RH hanya mengambil RH Jemaat Elim yang belum ditagih.
        $gab = $layanan->terbitkan($this->org['k']->uid, [$this->mj->id, $this->rh->id], true, '1');
        $this->assertCount(1, $gab);
        $this->assertSame(['RH-2027-01'], $gab[0]->baris->pluck('kode_edisi')->all());
        $this->assertSame(180000, $gab[0]->total);

        $this->expectException(ValidationException::class);
        $layanan->terbitkan($this->org['k']->uid, [$this->mj->id, $this->rh->id], true, '1');
    }

    public function test_gabungan_satu_invoice_berisi_dua_edisi(): void
    {
        $this->kunciSemua();
        $gab = app(InvoiceTerbitanService::class)->terbitkan($this->org['k']->uid, [$this->mj->id, $this->rh->id], true, '1');

        $elim = collect($gab)->firstWhere('penerima_nama', 'Jemaat Elim');
        $this->assertCount(3, $gab);
        $this->assertSame(['MJ-2027', 'RH-2027-01'], $elim->baris->pluck('kode_edisi')->all());
        $this->assertSame(900000 + 180000, $elim->total);
        $this->assertTrue($elim->gabungan());
    }

    public function test_pembayaran_pembatalan_dan_buka_kembali_batch(): void
    {
        $this->kunciSemua();
        $layanan = app(InvoiceTerbitanService::class);
        [$a, $b] = $layanan->terbitkan($this->org['k']->uid, [$this->mj->id], false, '1');

        try {
            app(BatchKlasisService::class)->bukaKembali($this->bMj, '1', 'koreksi');
            $this->fail('Harus ditolak selama ada invoice aktif');
        } catch (ValidationException) {
        }

        $layanan->catatBayar($a, 100000, '2026-12-21', 'TRANSFER', 'TRF-1', null, '1');
        $this->assertSame('Dibayar sebagian', $a->fresh()->statusBayar());
        $layanan->catatBayar($a, $a->fresh()->sisa(), '2026-12-21', 'TUNAI', null, null, '1');
        $this->assertSame('Lunas', $a->fresh()->statusBayar());
        try {
            $layanan->catatBayar($a, 1, '2026-12-21', 'TUNAI', null, null, '1');
            $this->fail('Lebih bayar harus ditolak');
        } catch (ValidationException) {
        }
        try {
            $layanan->batalkan($a, 'salah', '1');
            $this->fail('Invoice berpembayaran tidak boleh dibatalkan');
        } catch (ValidationException) {
        }

        $layanan->batalkan($b, 'salah jumlah', '1');
        $this->assertTrue($b->fresh()->batal());
        // Pesanan dari invoice yang dibatalkan bisa ditagih lagi, dengan nomor baru.
        $baru = $layanan->terbitkan($this->org['k']->uid, [$this->mj->id], false, '1');
        $this->assertSame(['SL-INV-2027-000004'], collect($baru)->pluck('nomor')->all());
    }

    public function test_dot_matrix_80_kolom_dan_terbilang(): void
    {
        $this->kunciSemua();
        Pengaturan::aktif()->update(['rekening_bank' => "BRI 0000-01-000001-50-1\na.n. PT SULO", 'alamat_perusahaan' => 'Jl. Contoh No. 1, Rantepao']);
        $inv = app(InvoiceTerbitanService::class)->terbitkan($this->org['k']->uid, [$this->mj->id, $this->rh->id], true, '1');
        $elim = collect($inv)->firstWhere('penerima_nama', 'Jemaat Elim');

        $teks = InvoiceDotMatrix::teks($elim, Pengaturan::aktif());
        foreach (explode("\r\n", rtrim($teks)) as $baris) {
            $this->assertLessThanOrEqual(80, strlen($baris), $baris);
            $this->assertMatchesRegularExpression('/^[\x20-\x7E]*$/', $baris);
        }
        $this->assertStringContainsString($elim->nomor, $teks);
        $this->assertStringContainsString('1.080.000', $teks);
        $this->assertStringContainsString('Satu juta delapan puluh ribu rupiah', $teks);
        $this->assertSame('Dua belas ribu lima ratus rupiah', Terbilang::rupiah(12500));
    }

    public function test_halaman_cetak_dan_tautan_publik(): void
    {
        $this->kunciSemua();
        $inv = app(InvoiceTerbitanService::class)->terbitkan($this->org['k']->uid, [$this->mj->id], false, '1')[0];
        $this->actingAs(User::factory()->peran('keuangan')->create());

        $this->get(route('invoice-terbitan.a5', $inv))->assertOk()->assertSee($inv->nomor)->assertSee('Terbilang');
        $this->get(route('invoice-terbitan.dot', $inv))->assertOk()->assertSee('Cetak dot matrix');
        $this->get(route('invoice-terbitan.dot', $inv).'?unduh=1')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=us-ascii');
        $this->get(route('invoice-terbitan.a5-klasis', ['tahun' => 2027, 'klasis' => $this->org['k']->uid]))->assertOk();
        $this->get(route('invoice-terbitan.rekap', ['tahun' => 2027, 'klasis' => $this->org['k']->uid]))->assertOk()->assertSee('Klasis Makassar · 2027');

        auth()->logout();
        $this->get(InvoiceTerbitanController::tautanPublik($inv))->assertOk()->assertSee($inv->nomor)->assertDontSee('0812 3456 789');
        $this->get(route('invoice-terbitan.publik', $inv))->assertForbidden();
        $this->get(route('invoice-terbitan.a5', $inv))->assertRedirect();
    }

    public function test_halaman_invoice_dengan_izin(): void
    {
        $this->kelas();
        $this->actingAs(User::factory()->peran('admin')->create());
        Livewire::test(TagihanTerbitan::class)
            ->assertSee('Batch klasis MJ-2027')->assertSee('Klasis Makassar')
            ->callAction('kunci', arguments: ['batch' => $this->bMj->id])
            ->callAction('invoiceEdisi', arguments: ['batch' => $this->bMj->id])
            ->assertNotified('3 invoice diterbitkan');
        $this->assertSame(3, InvoiceTerbitan::count());

        $this->actingAs(User::factory()->peran('petugas_pesanan')->create());
        $this->get('/admin/invoice-terbitan')->assertOk();
        Livewire::test(TagihanTerbitan::class)->assertActionHidden('gabungan');

        $this->actingAs(User::factory()->create());
        $this->get('/admin/invoice-terbitan')->assertForbidden();
    }

    public function test_tagihan_menjelaskan_alasan_dan_menautkan_ke_kelas_harga(): void
    {
        $this->rh->prices()->delete();
        app(CongregationPriceClassAssignmentService::class)->assign($this->org['elim']->uid, PublicationPriceClass::City);
        $t = app(TagihanJemaatService::class)->semua(2027);
        $this->assertSame([false, ['RH-2027-01']], [$t[$this->org['elim']->uid]['tanpa_kelas'], $t[$this->org['elim']->uid]['edisi_tanpa_harga']]);
        $this->assertTrue($t[$this->org['sion']->uid]['tanpa_kelas']);

        $this->actingAs(User::factory()->peran('petugas_terbitan')->create());
        $url = KelasHargaJemaatResource::urlBelumKlasis($this->org['k']->id);
        Livewire::test(TagihanJemaat::class)
            ->assertSee('Kelas belum ditetapkan')->assertSee('Harga edisi belum diisi: RH-2027-01')
            ->assertSee('Isi kelas harga')->assertSeeHtml(e($url));
        $this->get($url)->assertOk();

        // Tautan membuka kelas harga tersaring ke klasis dan tab Belum.
        Livewire::withQueryParams(['tab' => 'belum', 'filters' => ['klasis' => ['value' => (string) $this->org['k']->id], 'memesan' => ['isActive' => true], 'aktif' => ['value' => true]]])
            ->test(ListKelasHargaJemaat::class)
            ->assertSet('activeTab', 'belum')
            ->assertCanSeeTableRecords([$this->org['sion'], $this->org['ck']])
            ->assertCanNotSeeTableRecords([$this->org['elim']]);
    }

    public function test_tagihan_per_jemaat_sebelum_dan_sesudah_invoice(): void
    {
        $this->kelas();
        $t = app(TagihanJemaatService::class)->semua(2027);
        $elim = $t[$this->org['elim']->uid];
        // Belum dikunci: dihitung dengan kelas dan harga saat ini, ditandai perkiraan.
        $this->assertSame([20 * 45000 + 12 * 15000, true, true, false], [$elim['total'], $elim['perkiraan'], $elim['lengkap'], $elim['siap_invoice']]);

        app(BatchKlasisService::class)->kunci($this->bMj, null);
        $elim = app(TagihanJemaatService::class)->semua(2027)[$this->org['elim']->uid];
        $this->assertTrue($elim['siap_invoice']);
        $this->assertTrue($elim['perkiraan']); // RH belum dikunci

        $this->actingAs(User::factory()->peran('keuangan')->create());
        Livewire::test(TagihanJemaat::class)
            ->assertSee('Jemaat Elim')->assertSee('Rp 1.080.000')
            ->mountTableAction('rincian', $this->org['elim'])->assertSee('Perkiraan')->assertSee('Harga dibekukan')
            ->unmountAction()
            ->callTableAction('terbitkan', $this->org['elim'])
            ->assertNotified();
        $inv = InvoiceTerbitan::where('organization_id', $this->org['elim']->uid)->get();
        $this->assertSame([['MJ-2027'], 900000], [$inv->first()->baris->pluck('kode_edisi')->all(), $inv->first()->total]);
        $this->assertSame(1, InvoiceTerbitan::count()); // jemaat lain di klasis yang sama tidak ikut

        $this->get(route('invoice-terbitan.a5-jemaat', ['tahun' => 2027, 'organisasi' => $this->org['elim']->uid]))->assertOk()->assertSee($inv->first()->nomor);
        $this->get(route('invoice-terbitan.dot-jemaat', ['tahun' => 2027, 'organisasi' => $this->org['sion']->uid]))->assertNotFound();

        $this->actingAs(User::factory()->peran('petugas_terbitan')->create());
        Livewire::test(TagihanJemaat::class)->assertTableActionHidden('terbitkan', $this->org['sion']);
    }
}
