<?php

namespace Tests\Feature\Terbitan;

use App\Domain\Publication\Services\BulkOrderEntryService;
use App\Domain\Publication\Services\PublicationOrderBatchService;
use App\Domain\Publication\Services\RingkasanPesananService;
use App\Filament\Resources\Terbitan\Pages\ListPesananJemaat;
use App\Filament\Resources\Terbitan\Pages\MatriksPesananJemaat;
use App\Models\Organisasi;
use App\Models\Publication;
use App\Models\PublicationEdition;
use App\Models\PublicationOrderBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class RingkasanPesananTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Organisasi> */
    private array $org = [];

    private PublicationEdition $mj;

    private PublicationEdition $rh1;

    protected function setUp(): void
    {
        parent::setUp();
        $buat = function (string $k, string $nama, string $jenis, ?string $induk = null) {
            $this->org[$k] = Organisasi::create(['uid' => (string) Str::uuid(), 'nama' => $nama, 'jenis' => $jenis, 'induk_id' => $induk ? $this->org[$induk]->id : null, 'aktif' => true]);
        };
        $buat('w', 'Wilayah 4 Makassar', 'region');
        $buat('kmks', 'Klasis Makassar', 'classis', 'w');
        $buat('kpre', 'Klasis Parepare', 'classis', 'w');
        $buat('elim', 'Jemaat Elim', 'congregation', 'kmks');
        $buat('ck', 'C.K. Elim Atas', 'branch_congregation', 'elim');
        $buat('sion', 'Jemaat Sion', 'congregation', 'kpre');
        $buat('belum', 'Jemaat Belum Pesan', 'congregation', 'kpre');

        $pMj = Publication::create(['code' => 'MJ', 'name' => 'Membangun Jemaat', 'cycle_type' => 'ANNUAL', 'editions_per_year' => 1]);
        $pRh = Publication::create(['code' => 'RH', 'name' => 'ReHaT', 'cycle_type' => 'PERIODIC', 'editions_per_year' => 3, 'carry_forward_orders' => true]);
        $this->mj = PublicationEdition::create(['publication_id' => $pMj->id, 'year' => 2027, 'sequence' => 1, 'code' => 'MJ-2027', 'name' => 'Edisi 2027', 'status' => 'OPEN_FOR_ORDER']);
        $this->rh1 = PublicationEdition::create(['publication_id' => $pRh->id, 'year' => 2027, 'sequence' => 1, 'code' => 'RH-2027-01', 'name' => 'ReHaT Januari–April 2027', 'status' => 'OPEN_FOR_ORDER']);

        $bulk = app(BulkOrderEntryService::class);
        $k = fn ($x) => $this->org[$x]->uid;
        $batch = app(PublicationOrderBatchService::class);
        foreach ([[$this->mj, 'kmks'], [$this->mj, 'kpre'], [$this->rh1, 'kmks']] as [$e, $kl]) {
            $batch->getOrCreate($e, $k($kl));
        }
        $bulk->save($this->mj, [$k('elim') => 12, $k('ck') => 3], $k('kmks'));
        $bulk->save($this->mj, [$k('sion') => 7], $k('kpre'));
        $bulk->save($this->rh1, [$k('elim') => 5], $k('kmks'));
        PublicationOrderBatch::where('publication_edition_id', $this->mj->id)->where('klasis_organization_id', $k('kpre'))->update(['status' => 'VERIFIED']);
    }

    public function test_ringkasan_per_tahun_dengan_slot_edisi_yang_belum_dibuat(): void
    {
        $r = app(RingkasanPesananService::class)->ringkasan(2027);

        $this->assertSame(27, $r['eksemplar']);
        $this->assertSame(3, $r['tempat']);
        $this->assertSame(2, $r['klasis']);
        $this->assertSame([2, 4], [$r['dibuka'], $r['slot']]);

        [$mj, $rh] = $r['terbitan'];
        $this->assertSame(['MJ', 22, 3], [$mj['kode'], $mj['eksemplar'], $mj['pemesan']]);
        $this->assertSame(['draft' => 1, 'verifikasi' => 1, 'kunci' => 0], $mj['slot'][0]['batch']);

        // ReHaT: 3 slot, Edisi II perlu dibuat (merah), Edisi III menyusul.
        $this->assertCount(3, $rh['slot']);
        $this->assertSame(['Januari–April', 'Mei–Agustus', 'September–Desember'], array_column($rh['slot'], 'periode'));
        $this->assertSame([true, false, false], array_column($rh['slot'], 'ada'));
        $this->assertTrue($rh['slot'][1]['perlu']);
        $this->assertFalse($rh['slot'][2]['perlu']);
        $this->assertSame('RH-2027-02', $rh['slot'][1]['kode']);
    }

    public function test_halaman_ringkasan_dan_pilihan_edisi(): void
    {
        $this->actingAs(User::factory()->peran('pembaca')->create());

        $this->get('/admin/pesanan-jemaat')->assertOk()
            ->assertSee('Membangun Jemaat 2027')->assertSee('Semua edisi 2027')
            ->assertSee('ReHaT II · Mei–Agustus')->assertSee('Belum dibuat')->assertSee('Matriks');

        Livewire::test(ListPesananJemaat::class)
            ->assertSet('tahun', 2027)
            ->assertSet('edisi', $this->mj->id) // edisi dengan pesanan terbanyak
            ->assertCountTableRecords(3)
            ->call('pilihEdisi', $this->rh1->id)
            ->assertCountTableRecords(1)
            ->call('pilihEdisi', (string) Str::uuid()) // bukan edisi tahun ini: diabaikan
            ->assertSet('edisi', $this->rh1->id);
    }

    public function test_matriks_per_klasis_dan_yang_belum_memesan(): void
    {
        $this->actingAs(User::factory()->peran('pembaca')->create());

        $m = app(RingkasanPesananService::class)->matriks(2027);
        $this->assertCount(4, $m['kolom']);
        $this->assertSame(['Klasis Makassar', 'Klasis Parepare'], array_column($m['grup'], 'klasis'));
        $this->assertSame(15, $m['grup'][0]['subtotal'][$this->mj->id]);
        $this->assertSame(['Jemaat Elim', 'C.K. Elim Atas'], array_column($m['grup'][0]['baris'], 'nama'));

        $belumRh = app(RingkasanPesananService::class)->matriks(2027, 'belum:RH');
        $this->assertEqualsCanonicalizing(['C.K. Elim Atas', 'Jemaat Sion', 'Jemaat Belum Pesan'], collect($belumRh['grup'])->flatMap(fn ($g) => array_column($g['baris'], 'nama'))->all());

        $this->get('/admin/pesanan-jemaat/matriks')->assertOk()->assertSee('Klasis Parepare')->assertSee('ReHaT I');
        Livewire::test(MatriksPesananJemaat::class)
            ->set('cari', 'sion')->assertSee('Jemaat Sion')->assertDontSee('Jemaat Elim')
            ->set('cari', '')->set('tampil', 'belum:MJ')->assertSee('Jemaat Belum Pesan')->assertDontSee('Jemaat Sion')
            ->set('tampil', 'apa saja')->assertSee('Jemaat Sion');
    }

    public function test_tanpa_izin_tidak_bisa_membuka(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/admin/pesanan-jemaat')->assertForbidden();
        $this->get('/admin/pesanan-jemaat/matriks')->assertForbidden();
    }
}
