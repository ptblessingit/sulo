<?php

namespace Tests\Feature\Terbitan;

use App\Domain\Publication\Services\ImporPesananService;
use App\Enums\ImporPesananStatus as S;
use App\Enums\PublicationOrderBatchStatus;
use App\Enums\PublicationOrderChangeType;
use App\Filament\Resources\Terbitan\Pages\ListImporPesanan;
use App\Filament\Resources\Terbitan\Pages\ListPesananJemaat;
use App\Filament\Resources\Terbitan\Pages\ViewImporPesanan;
use App\Filament\Resources\Terbitan\RelationManagers\BarisImporRelationManager;
use App\Models\ImporPesanan;
use App\Models\ImporPesananBaris;
use App\Models\Organisasi;
use App\Models\Publication;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\PublicationOrderBatch;
use App\Models\PublicationOrderChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Tests\TestCase;

class ImporPesananTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Organisasi> */
    private array $org = [];

    private const KEPALA = ['No', 'Wilayah', 'Klasis', 'Jemaat / tempat pelayanan', 'Jenis', 'Item', 'Jumlah', 'No. HP pemesan'];

    private const MJ = 'MJ-2027 — Membangun Jemaat Edisi 2027';

    private const RH = 'RH-2027-01 — ReHaT Januari–April 2027';

    /** Excel tiruan dengan bentuk yang sama seperti ekspor "Daftar Pemesan" SIGET. Data fiktif. */
    private function excel(array $baris, array $kepala = self::KEPALA): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pms').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        foreach (['GEREJA TORAJA — SIGET', 'Daftar Pemesan Membangun Jemaat (MJ) dan ReHaT', 'Tahun terbitan: 2027', 'Dicetak: 10/12/2026 13:27 WITA', ''] as $judul) {
            $w->addRow(Row::fromValues([$judul]));
        }
        $w->addRow(Row::fromValues($kepala));
        foreach ($baris as $i => $b) {
            $w->addRow(Row::fromValues([$i + 1, ...$b]));
        }
        $w->addRow(Row::fromValues(['Berisi data pribadi (nomor HP pemesan). Jangan disebarkan.']));
        $w->close();

        return $path;
    }

    private function contohBaris(): array
    {
        return [
            ['Wilayah 2 Rantepao', 'Klasis Rantepao', 'Jemaat Elim', 'Jemaat', self::MJ, 12, '081200000001'],
            ['Wilayah 2 Rantepao', 'Klasis Rantepao', 'Jemaat Elim', 'Jemaat', self::RH, 5, '081200000001'],
            ['Wilayah 2 Rantepao', 'Klasis Rantepao', "Jemaat Pao Singki'", 'Jemaat', self::MJ, 7, '081200000002'],
            ['Wilayah 2 Rantepao', 'Klasis Rantepao', 'C.K. Elim Atas', 'C.K.', self::MJ, 3, '081200000003'],
            ['Wilayah 3 Makale', 'Klasis Makale', 'Jemaat Sion', 'Jemaat', self::MJ, 4, '081200000004'],
        ];
    }

    private function organisasi(): void
    {
        $buat = function (string $k, string $nama, string $jenis, ?string $induk = null) {
            $this->org[$k] = Organisasi::create(['uid' => (string) Str::uuid(), 'nama' => $nama, 'jenis' => $jenis, 'induk_id' => $induk ? $this->org[$induk]->id : null, 'aktif' => true]);
        };
        $buat('w2', 'Wilayah 2 Rantepao', 'region');
        $buat('w3', 'Wilayah 3 Makale', 'region');
        $buat('rantepao', 'Klasis Rantepao', 'classis', 'w2');
        $buat('makale', 'Klasis Makale', 'classis', 'w3');
        $buat('elim', 'Jemaat Elim', 'congregation', 'rantepao');
        $buat('pao', 'Jemaat Pao Singki’', 'congregation', 'rantepao'); // apostrof berbeda dari Excel
        $buat('ck', 'C.K. Elim Atas', 'branch_congregation', 'elim');
        $buat('sion', 'Jemaat Sion', 'congregation', 'rantepao'); // pindah klasis sejak Excel dibuat
    }

    private function terbitan(): void
    {
        Publication::create(['code' => 'MJ', 'name' => 'Membangun Jemaat', 'cycle_type' => 'ANNUAL']);
        Publication::create(['code' => 'RH', 'name' => 'ReHaT', 'cycle_type' => 'PERIODIC', 'editions_per_year' => 3, 'carry_forward_orders' => true]);
    }

    private function svc(): ImporPesananService
    {
        return app(ImporPesananService::class);
    }

    private function statusBaris(ImporPesanan $i, int $no): S
    {
        return $i->baris()->where('no_baris', $no)->firstOrFail()->status;
    }

    public function test_membaca_excel_daftar_pemesan(): void
    {
        $i = $this->svc()->baca($this->excel($this->contohBaris()), 'pemesan.xlsx');

        $this->assertSame(5, $i->jumlah_baris);
        $this->assertStringContainsString('Dicetak: 10/12/2026 13:27 WITA', $i->keterangan_berkas);
        $b = $i->baris()->orderBy('no_baris')->get();
        $this->assertSame(['MJ-2027', 'RH-2027-01'], $b->pluck('kode_edisi')->unique()->values()->all());
        $this->assertSame(31, (int) $b->sum('jumlah'));
        $this->assertSame(['C.K. Elim Atas', 'C.K.', '081200000003'], [$b[3]->unit, $b[3]->jenis, $b[3]->telepon]);
    }

    public function test_berkas_lain_ditolak(): void
    {
        $this->expectException(RuntimeException::class);
        $this->svc()->baca($this->excel([['a', 'b']], ['Nama', 'Alamat']), 'lain.xlsx');
    }

    public function test_menunggu_bila_belum_ada_data_organisasi_lalu_cocok_setelah_sinkron(): void
    {
        $i = $this->svc()->baca($this->excel($this->contohBaris()), 'pemesan.xlsx');
        $this->assertSame([S::Menunggu->value => 5], $this->svc()->cocokkan($i));

        $this->organisasi();
        $this->svc()->cocokkan($i);

        $this->assertSame(S::Cocok, $this->statusBaris($i, 1));
        $this->assertSame(S::Cocok, $this->statusBaris($i, 3), 'Apostrof berbeda tetap cocok.');
        $this->assertSame(S::Cocok, $this->statusBaris($i, 4), 'C.K. dicocokkan lewat klasis Jemaat induknya.');
        $sion = $i->baris()->where('no_baris', 5)->first();
        $this->assertSame(S::Ragu, $sion->status, 'Cocok di klasis lain harus ditinjau.');
        $this->assertSame($this->org['sion']->uid, $sion->organization_id);
        $this->assertStringContainsString('Klasis Rantepao', $sion->catatan);
    }

    public function test_nama_ganda_dan_baris_ganda_perlu_ditinjau(): void
    {
        $this->organisasi();
        Organisasi::create(['uid' => (string) Str::uuid(), 'nama' => 'Jemaat Elim', 'jenis' => 'congregation', 'induk_id' => $this->org['makale']->id, 'aktif' => true]);
        $baris = [
            ['W', 'Klasis Rantepao', 'Jemaat Elim', 'Jemaat', self::MJ, 1, null],
            ['W', 'Klasis Rantepao', 'Jemaat Elim', 'Jemaat', self::MJ, 2, null],
            ['W', 'Klasis Toraja Barat', 'Jemaat Elim', 'Jemaat', self::MJ, 3, null],
            ['W', 'Klasis Rantepao', 'Jemaat Tidak Ada', 'Jemaat', self::MJ, 3, null],
            ['W', 'Klasis Rantepao', 'Jemaat Elim', 'Jemaat', self::RH, 0, null],
        ];
        $i = $this->svc()->baca($this->excel($baris), 'x.xlsx');
        $this->svc()->cocokkan($i);

        $this->assertSame([S::Ragu, S::Ragu, S::TidakCocok, S::TidakCocok, S::Dilewati], collect(range(1, 5))->map(fn ($n) => $this->statusBaris($i, $n))->all());
    }

    public function test_simpan_menjadi_pesanan_dengan_batch_klasis_dan_nomor_hp(): void
    {
        $this->organisasi();
        $this->terbitan();
        $i = $this->svc()->baca($this->excel($this->contohBaris()), 'pemesan.xlsx');
        $this->svc()->cocokkan($i);

        $h = $this->svc()->simpan($i);
        $this->assertSame(4, $h['tanpa_edisi'], 'Edisi belum ada: tidak ada yang disimpan.');

        $this->assertSame(['dibuat' => ['MJ-2027', 'RH-2027-01'], 'tanpa_terbitan' => []], $this->svc()->buatEdisiYangKurang($i));
        $rh = PublicationEdition::where('code', 'RH-2027-01')->first();
        $this->assertSame([2027, 1, 'ReHaT Januari–April 2027'], [$rh->year, $rh->sequence, $rh->name]);

        $this->svc()->pilihManual($i->baris()->where('no_baris', 5)->first(), $this->org['sion']->uid);
        $h = $this->svc()->simpan($i);
        $this->assertSame(5, $h['tersimpan']);

        $elim = PublicationEditionOrder::where('organization_id', $this->org['elim']->uid)->whereHas('edition', fn ($q) => $q->where('code', 'MJ-2027'))->first();
        $this->assertSame(12, $elim->quantity);
        $this->assertSame(PublicationOrderChangeType::NewOrder, $elim->change_type);
        $this->assertSame('081200000001', $elim->telepon());
        $this->assertSame('PEMULIHAN_EXCEL', PublicationOrderChange::where('publication_edition_order_id', $elim->id)->value('source'));
        // Elim, Pao, C.K., dan Sion (kini di Rantepao) masuk satu batch Klasis Rantepao untuk MJ.
        $this->assertSame(2, PublicationOrderBatch::count(), 'Satu batch Rantepao untuk MJ dan satu untuk RH.');
        $this->assertTrue(PublicationOrderBatch::where('klasis_organization_id', $this->org['rantepao']->uid)->exists());
        $this->assertSame(31, (int) PublicationEditionOrder::sum('quantity'));
        $this->assertNotNull($i->fresh()->disimpan_pada);
    }

    public function test_simpan_aman_diulang_dan_tidak_menimpa_pesanan_berbeda(): void
    {
        $this->organisasi();
        $this->terbitan();
        $i = $this->svc()->baca($this->excel($this->contohBaris()), 'a.xlsx');
        $this->svc()->cocokkan($i);
        $this->svc()->buatEdisiYangKurang($i);
        $this->svc()->simpan($i);
        $this->assertSame(0, $this->svc()->simpan($i)['tersimpan']);

        $baris = $this->contohBaris();
        $baris[0][5] = 99; // Elim MJ berbeda
        $j = $this->svc()->baca($this->excel($baris), 'b.xlsx');
        $this->svc()->cocokkan($j);
        $h = $this->svc()->simpan($j);

        $this->assertSame(1, $h['bentrok']);
        $this->assertSame(3, $h['sudah_ada']);
        $this->assertSame(12, PublicationEditionOrder::where('organization_id', $this->org['elim']->uid)->whereHas('edition', fn ($q) => $q->where('code', 'MJ-2027'))->value('quantity'));
        $this->assertSame(S::Ragu, $this->statusBaris($j, 1));
    }

    public function test_batch_klasis_terkunci_tidak_diubah(): void
    {
        $this->organisasi();
        $this->terbitan();
        $i = $this->svc()->baca($this->excel(array_slice($this->contohBaris(), 0, 1)), 'a.xlsx');
        $this->svc()->cocokkan($i);
        $this->svc()->buatEdisiYangKurang($i);
        PublicationOrderBatch::create(['publication_edition_id' => PublicationEdition::where('code', 'MJ-2027')->value('id'), 'klasis_organization_id' => $this->org['rantepao']->uid, 'status' => PublicationOrderBatchStatus::Locked]);

        $this->assertSame(1, $this->svc()->simpan($i)['terkunci']);
        $this->assertSame(0, PublicationEditionOrder::count());
    }

    public function test_edisi_tanpa_terbitan_dilaporkan(): void
    {
        $i = $this->svc()->baca($this->excel($this->contohBaris()), 'a.xlsx');

        $this->assertSame(['dibuat' => [], 'tanpa_terbitan' => ['MJ', 'RH']], $this->svc()->buatEdisiYangKurang($i));
    }

    public function test_layar_unggah_tinjau_dan_simpan(): void
    {
        Storage::fake('local');
        $this->organisasi();
        $this->terbitan();
        $this->actingAs(User::factory()->peran('petugas_pesanan')->create());

        $berkas = UploadedFile::fake()->createWithContent('Daftar Pemesan.xlsx', file_get_contents($this->excel($this->contohBaris())));
        Livewire::test(ListImporPesanan::class)
            ->callAction('unggah', ['berkas' => $berkas])
            ->assertNotified('5 baris dibaca');

        $i = ImporPesanan::firstOrFail();
        $this->assertSame('Daftar Pemesan.xlsx', $i->nama_berkas);
        $this->assertSame([], Storage::disk('local')->allFiles('impor-pesanan'), 'Berkas asli (berisi nomor HP) dihapus setelah dibaca.');

        $sion = ImporPesananBaris::where('no_baris', 5)->first();
        Livewire::test(BarisImporRelationManager::class, ['ownerRecord' => $i, 'pageClass' => ViewImporPesanan::class])
            ->filterTable('status', S::Ragu->value)
            ->assertCanSeeTableRecords([$sion])
            ->callTableAction('pilih', $sion, ['organization_id' => $this->org['sion']->uid])
            ->assertHasNoTableActionErrors();

        Livewire::test(ViewImporPesanan::class, ['record' => $i->getRouteKey()])
            ->callAction('edisi')
            ->callAction('simpan')
            ->assertNotified('Penyimpanan selesai');

        $this->assertSame(5, PublicationEditionOrder::count());
        // Daftar menampilkan pesanan edisi yang dipilih di kartu edisi.
        $daftar = Livewire::test(ListPesananJemaat::class);
        foreach (PublicationEdition::all() as $e) {
            $daftar->call('pilihEdisi', $e->id)
                ->assertCanSeeTableRecords(PublicationEditionOrder::where('publication_edition_id', $e->id)->get())
                ->assertCanNotSeeTableRecords(PublicationEditionOrder::where('publication_edition_id', '!=', $e->id)->get());
        }
    }

    public function test_izin(): void
    {
        $this->actingAs(User::factory()->peran('pembaca')->create());
        $this->get('/admin/pesanan-jemaat')->assertOk();
        $this->get('/admin/impor-pesanan')->assertForbidden();

        $this->actingAs(User::factory()->peran('petugas_pesanan')->create());
        $this->get('/admin/impor-pesanan')->assertOk();
    }
}
