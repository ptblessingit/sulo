<?php

namespace Tests\Feature\Pemulihan;

use App\Domain\Publication\Services\BatchKlasisService;
use App\Domain\Publication\Services\BulkOrderEntryService;
use App\Domain\Publication\Services\CongregationPriceClassAssignmentService;
use App\Domain\Publication\Services\InvoiceTerbitanService;
use App\Domain\Publication\Services\TagihanJemaatService;
use App\Domain\Publication\Services\UbahPesananService;
use App\Enums\PublicationPriceClass;
use App\Models\AlamatOrganisasi;
use App\Models\InvoiceTerbitan;
use App\Models\Organisasi;
use App\Models\Publication;
use App\Models\PublicationEdition;
use App\Models\PublicationOrderBatch;
use App\Models\PublicationOrderChange;
use App\Models\PublicationPriceClassLog;
use App\Services\Pemulihan\PemulihanSigetLama;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PemulihanSigetLamaTest extends TestCase
{
    use RefreshDatabase;

    private array $o = [];

    private string $berkas;

    protected function setUp(): void
    {
        parent::setUp();
        $buat = function (string $k, string $nama, string $jenis, ?string $induk, ?string $simpeg, ?string $kode = null) {
            $this->o[$k] = Organisasi::create(['uid' => (string) Str::uuid(), 'nama' => $nama, 'jenis' => $jenis, 'induk_id' => $induk ? $this->o[$induk]->id : null,
                'aktif' => true, 'simpeg_id' => $simpeg, 'simpeg_kode' => $kode]);
        };
        $buat('w', 'Wilayah 1', 'region', null, '10');
        $buat('k', 'Klasis Kalaena', 'classis', 'w', '20');
        $buat('a', 'Jemaat Alfa', 'congregation', 'k', '101', 'JMT-ALFA');
        $buat('b', 'Jemaat Beta', 'congregation', 'k', '102', 'JMT-BETA');
        $buat('c', 'Jemaat Gamma', 'congregation', 'k', '999', 'JMT-GAMMA'); // id berubah, kode sama
        $buat('tk', 'T.K. Pomala', 'worship_place', 'a', '104');
        $e = PublicationEdition::create(['publication_id' => Publication::create(['code' => 'MJ', 'name' => 'MJ', 'cycle_type' => 'ANNUAL'])->id,
            'year' => 2027, 'sequence' => 1, 'code' => 'MJ-2027', 'name' => 'Edisi 2027', 'status' => 'OPEN_FOR_ORDER']);
        $e->orders()->create(['organization_id' => $this->o['a']->uid, 'quantity' => 10]);

        // Beta sudah ditetapkan Desa di SULO; SIGET lama bilang Kota: tidak ditimpa.
        app(CongregationPriceClassAssignmentService::class)->assign($this->o['b']->uid, PublicationPriceClass::Village);
        AlamatOrganisasi::create(['organisasi_id' => $this->o['b']->id, 'alamat' => 'Jl. Baru 1']);

        $this->berkas = tempnam(sys_get_temp_dir(), 'pulih');
        file_put_contents($this->berkas, json_encode(['format' => PemulihanSigetLama::FORMAT, 'sumber' => 'uji',
            'kelas' => [
                ['simpeg_id' => '101', 'kode' => 'JMT-ALFA', 'nama' => 'Jemaat Alfa', 'kelas' => 'CITY'],
                ['simpeg_id' => '102', 'kode' => 'JMT-BETA', 'nama' => 'Jemaat Beta', 'kelas' => 'CITY'],
                ['simpeg_id' => '103', 'kode' => 'JMT-GAMMA', 'nama' => 'Jemaat Gamma', 'kelas' => 'VILLAGE'],
                ['simpeg_id' => '555', 'kode' => 'JMT-HILANG', 'nama' => 'Jemaat Hilang', 'kelas' => 'VILLAGE'],
                ['simpeg_id' => '20', 'kode' => null, 'nama' => 'Klasis Kalaena', 'kelas' => 'CITY'],
            ],
            'alamat' => [
                ['simpeg_id' => '101', 'kode' => 'JMT-ALFA', 'penerima' => 'Jemaat Alfa', 'alamat' => 'Desa Salulemo, Kec. Baebunta', 'klasis' => 'Kalaena', 'lembar' => 'WIL. 1', 'baris' => 10],
                ['simpeg_id' => '102', 'kode' => 'JMT-BETA', 'penerima' => 'Jemaat Beta', 'alamat' => 'Jl. Lama 2', 'klasis' => 'Kalaena', 'lembar' => 'WIL. 1', 'baris' => 11],
                ['simpeg_id' => null, 'kode' => null, 'penerima' => 'TK. Pomala', 'alamat' => 'Gereja Toraja TK. Pomala', 'klasis' => 'Kalaena', 'lembar' => 'WIL. 1', 'baris' => 68],
                ['simpeg_id' => null, 'kode' => null, 'penerima' => 'Jemaat Entah', 'alamat' => 'x', 'klasis' => 'Kalaena', 'lembar' => 'WIL. 1', 'baris' => 70],
            ],
            'pesanan' => [
                ['simpeg_id' => '101', 'kode' => 'JMT-ALFA', 'nama' => 'Jemaat Alfa', 'edisi' => 'MJ-2027', 'jumlah' => 12],
                ['simpeg_id' => '102', 'kode' => 'JMT-BETA', 'nama' => 'Jemaat Beta', 'edisi' => 'MJ-2027', 'jumlah' => 5],
            ],
        ]));
    }

    public function test_uji_tidak_mengubah_apa_pun_lalu_simpan_tanpa_menimpa(): void
    {
        $this->artisan('sulo:pulihkan-siget-lama', ['berkas' => $this->berkas])->assertSuccessful()->expectsOutputToContain('UJI');
        $this->assertNull($this->o['a']->kelasHarga()->first());
        $this->assertSame(1, AlamatOrganisasi::count());

        $p = app(PemulihanSigetLama::class);
        $p->jalankan(PemulihanSigetLama::baca($this->berkas), simpan: true);
        $this->assertSame(['baru' => 2, 'beda_tidak_ditimpa' => 1, 'organisasi_tidak_ditemukan' => 1, 'bukan_pemesan' => 1], $p->ringkasan['kelas']);
        $this->assertSame(['baru' => 2, 'beda_tidak_ditimpa' => 1, 'organisasi_tidak_ditemukan' => 1], $p->ringkasan['alamat']);
        $this->assertSame(['jumlah_beda' => 1, 'tidak_ada_di_sulo' => 1], $p->ringkasan['pesanan']);

        $this->assertSame(PublicationPriceClass::City, $this->o['a']->kelasHarga()->first()->price_class);
        $this->assertSame(PublicationPriceClass::Village, $this->o['b']->kelasHarga()->first()->price_class); // tidak ditimpa
        $this->assertSame(PublicationPriceClass::Village, $this->o['c']->kelasHarga()->first()->price_class); // lewat kode
        $this->assertSame(PemulihanSigetLama::ALASAN, PublicationPriceClassLog::where('organization_id', $this->o['a']->uid)->first()->reason);

        $this->assertSame(['Desa Salulemo, Kec. Baebunta', 'SIGET_LAMA', 'Jemaat Alfa'], [$this->o['a']->alamat()->first()->alamat, $this->o['a']->alamat()->first()->sumber, $this->o['a']->alamat()->first()->nama_penerima]);
        $this->assertSame('Jl. Baru 1', $this->o['b']->alamat()->first()->alamat);
        $this->assertSame('Gereja Toraja TK. Pomala', $this->o['tk']->alamat()->first()->alamat); // lewat nama + klasis

        $csv = file_get_contents($p->tulisLaporan(sys_get_temp_dir().'/lap-'.uniqid().'.csv'));
        $this->assertStringContainsString('beda_tidak_ditimpa', $csv);
        $this->assertStringContainsString('dicocokkan lewat kode SIMPEG', $csv);

        // Dijalankan ulang: semua sudah sama.
        $p->jalankan(PemulihanSigetLama::baca($this->berkas), simpan: true);
        $this->assertSame(2, $p->ringkasan['kelas']['sama']);
        $this->assertArrayNotHasKey('baru', $p->ringkasan['kelas']);
    }

    public function test_berkas_salah_ditolak(): void
    {
        file_put_contents($this->berkas, '{"format":"lain"}');
        $this->artisan('sulo:pulihkan-siget-lama', ['berkas' => $this->berkas])->assertFailed();
    }

    public function test_format_2_menyelaraskan_pesanan_kontak_dan_mengimpor_invoice_lama(): void
    {
        $e = PublicationEdition::where('code', 'MJ-2027')->first();
        $e->prices()->create(['price_class' => 'CITY', 'unit_price' => 100000]);
        $e->prices()->create(['price_class' => 'VILLAGE', 'unit_price' => 85000]);
        $e->orders()->delete();
        $bulk = app(BulkOrderEntryService::class);
        $bulk->save($e, [$this->o['a']->uid => 10, $this->o['b']->uid => 3], $this->o['k']->uid, 'PEMULIHAN_EXCEL');
        // Beta sudah diubah di SULO setelah impor Excel: dipertahankan.
        app(UbahPesananService::class)->ubah($e, $this->o['b']->uid, 5, 'Permintaan Majelis');

        $d = json_decode(file_get_contents($this->berkas), true);
        $d['format'] = PemulihanSigetLama::FORMAT_2;
        $d['pesanan'] = [
            ['simpeg_id' => '101', 'kode' => 'JMT-ALFA', 'nama' => 'Jemaat Alfa', 'edisi' => 'MJ-2027', 'jumlah' => 12, 'kontak' => ['contact_name' => 'Ibu Ani', 'contact_phone' => '0811', 'delivery_address' => 'Jl. Alfa', 'submitted_at' => '2026-11-01']],
            ['simpeg_id' => '102', 'kode' => 'JMT-BETA', 'nama' => 'Jemaat Beta', 'edisi' => 'MJ-2027', 'jumlah' => 7, 'kontak' => null],
            ['simpeg_id' => '103', 'kode' => 'JMT-GAMMA', 'nama' => 'Jemaat Gamma', 'edisi' => 'MJ-2027', 'jumlah' => 4, 'kontak' => ['contact_name' => 'Pak Budi', 'contact_phone' => '0822', 'delivery_address' => 'Kampung Gamma', 'submitted_at' => '2026-11-02']],
            ['simpeg_id' => '104', 'kode' => null, 'nama' => 'T.K. Pomala', 'edisi' => 'MJ-2027', 'jumlah' => 0, 'kontak' => null],
        ];
        $d['invoice'] = [
            ['nomor' => 'INV-2027-000001', 'status' => 'ISSUED', 'edisi' => 'MJ-2027', 'tanggal' => '2026-11-24', 'diterbitkan' => '2026-11-24 10:56:22', 'total' => 1200000,
                'simpeg_id' => '101', 'kode' => 'JMT-ALFA', 'nama' => 'Jemaat Alfa', 'jumlah' => 12, 'kelas' => 'CITY', 'harga' => 100000, 'subtotal' => 1200000],
            ['nomor' => 'INV-2027-000002', 'status' => 'CANCELLED', 'edisi' => 'MJ-2027', 'tanggal' => '2026-11-24', 'total' => 255000, 'alasan_batal' => 'Jumlah diubah', 'dibatalkan' => '2026-11-28T14:49:04+08:00',
                'simpeg_id' => '103', 'kode' => 'JMT-GAMMA', 'nama' => 'Jemaat Gamma', 'jumlah' => 3, 'kelas' => 'VILLAGE', 'harga' => 85000, 'subtotal' => 255000],
            ['nomor' => 'INV-2027-000003', 'status' => 'ISSUED', 'edisi' => 'MJ-2027', 'tanggal' => '2026-11-28', 'total' => 340000,
                'simpeg_id' => '103', 'kode' => 'JMT-GAMMA', 'nama' => 'Jemaat Gamma', 'jumlah' => 4, 'kelas' => 'VILLAGE', 'harga' => 85000, 'subtotal' => 340000],
        ];
        file_put_contents($this->berkas, json_encode($d));

        // Uji: tidak ada yang berubah.
        $p = app(PemulihanSigetLama::class);
        $p->jalankan(PemulihanSigetLama::baca($this->berkas));
        $this->assertSame(['perbarui' => 1, 'beda_sulo_dipertahankan' => 1, 'tambah' => 1, 'sama' => 1], $p->ringkasan['pesanan']);
        $this->assertSame(['impor' => 3], $p->ringkasan['invoice']);
        $this->assertSame(0, InvoiceTerbitan::count());

        $p->jalankan(PemulihanSigetLama::baca($this->berkas), simpan: true);
        $q = fn ($k) => $e->orders()->where('organization_id', $this->o[$k]->uid)->first();
        $this->assertSame([12, 5, 4], [$q('a')->quantity, $q('b')->quantity, $q('c')->quantity]);
        $this->assertSame(PemulihanSigetLama::SUMBER_PESANAN, PublicationOrderChange::where('publication_edition_order_id', $q('c')->id)->value('source'));
        $this->assertSame(['Pak Budi', 'siget-lama'], [$q('c')->metadata['public_order']['contact_name'], $q('c')->metadata['public_order']['dipulihkan_dari']]);
        $this->assertSame(['diisi' => 2], $p->ringkasan['kontak']);
        // Gamma belum punya alamat: diisi dari alamat kirim formulir; Alfa sudah punya dari Alamat.xlsm.
        $this->assertSame(['Kampung Gamma', 'SIGET_LAMA_FORM', '0822'], [$this->o['c']->alamat()->first()->alamat, $this->o['c']->alamat()->first()->sumber, $this->o['c']->alamat()->first()->telepon]);
        $this->assertSame('Desa Salulemo, Kec. Baebunta', $this->o['a']->alamat()->first()->alamat);

        $inv = InvoiceTerbitan::orderBy('nomor')->get();
        $this->assertSame(['TERBIT', 'BATAL', 'TERBIT'], $inv->pluck('status')->all());
        $this->assertSame([1200000, 'Klasis Kalaena', 'CITY', '2026-11-24'], [$inv[0]->total, $inv[0]->klasis_nama, $inv[0]->kelas_harga, $inv[0]->tanggal->toDateString()]);
        $this->assertStringContainsString('Dibatalkan di SIGET lama', $inv[1]->alasan_batal);
        $svc = app(InvoiceTerbitanService::class);
        $this->assertSame(12, $svc->tertagih([$q('a')->id])[$q('a')->id]);
        $this->assertSame(4, $svc->tertagih([$q('c')->id])[$q('c')->id]);
        $this->assertSame(85000, (int) $q('c')->unit_price_snapshot);
        $t = app(TagihanJemaatService::class)->satu(2027, $this->o['a']->uid);
        $this->assertSame([1200000, 0, 0], [$t['diinvoice'], $t['susulan_eks'], $t['kredit_eks']]);

        // Mengunci batch klasis tetap memakai harga invoice lama walau harga edisi berubah.
        $e->prices()->where('price_class', 'CITY')->update(['unit_price' => 99999]);
        $batch = PublicationOrderBatch::where('publication_edition_id', $e->id)->where('klasis_organization_id', $this->o['k']->uid)->first();
        app(BatchKlasisService::class)->kunci($batch, null);
        $this->assertSame([100000, 1200000], [(int) $q('a')->unit_price_snapshot, (int) $q('a')->subtotal]);

        // Dijalankan ulang: invoice tidak diimpor dua kali, pesanan sudah sama.
        $p->jalankan(PemulihanSigetLama::baca($this->berkas), simpan: true);
        $this->assertSame(['sudah_ada' => 3], $p->ringkasan['invoice']);
        $this->assertSame(3, InvoiceTerbitan::count());
        $this->assertArrayNotHasKey('perbarui', $p->ringkasan['pesanan']);
    }
}
