<?php

namespace Tests\Feature;

use App\Filament\Resources\Organisasi\Pages\ListOrganisasi;
use App\Models\AlamatOrganisasi;
use App\Models\Organisasi;
use App\Models\SinkronOrganisasi;
use App\Models\User;
use App\Services\Organisasi\SinkronOrganisasiGagal;
use App\Services\Organisasi\SinkronOrganisasiService;
use App\Services\Organisasi\SumberOrganisasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SinkronOrganisasiTest extends TestCase
{
    use RefreshDatabase;

    private function contoh(): array
    {
        return [
            ['siget_id' => 1, 'kode' => 'W1', 'nama' => 'Wilayah 1', 'jenis' => 'Wilayah', 'induk_siget_id' => null],
            ['siget_id' => 3, 'kode' => 'J-PS', 'nama' => "Jemaat Pao Singki'", 'jenis' => 'jemaat', 'induk_siget_id' => 2],
            ['siget_id' => 2, 'kode' => 'K-01', 'nama' => 'Klasis Rantepao', 'jenis' => 'klasis', 'induk_siget_id' => 1],
        ];
    }

    private function sinkron(array $baris, bool $paksa = false)
    {
        return app(SinkronOrganisasiService::class)->jalankan($baris, 'uji', paksa: $paksa);
    }

    public function test_membuat_organisasi_dan_menghubungkan_induk_walau_urutan_acak(): void
    {
        $hasil = $this->sinkron($this->contoh());

        $this->assertSame([3, 3, 0, 0], [$hasil->jumlah_baris, $hasil->jumlah_baru, $hasil->jumlah_diubah, $hasil->jumlah_dinonaktifkan]);
        $jemaat = Organisasi::where('siget_id', 3)->first();
        $this->assertSame('Klasis Rantepao', $jemaat->induk->nama);
        $this->assertSame('Wilayah 1', $jemaat->induk->induk->nama);
        $this->assertSame('wilayah', Organisasi::where('siget_id', 1)->value('jenis'));
    }

    public function test_sinkron_ulang_memperbarui_dan_menonaktifkan_yang_hilang(): void
    {
        $this->sinkron($this->contoh());
        $idLokalJemaat = Organisasi::where('siget_id', 3)->value('id');

        $baru = $this->contoh();
        $baru[2]['nama'] = 'Klasis Rantepao Utara';
        unset($baru[1]); // jemaat hilang dari SIGET
        $hasil = $this->sinkron(array_values($baru));

        $this->assertSame([0, 1, 1], [$hasil->jumlah_baru, $hasil->jumlah_diubah, $hasil->jumlah_dinonaktifkan]);
        $this->assertSame('Klasis Rantepao Utara', Organisasi::where('siget_id', 2)->value('nama'));
        // Tidak dihapus, hanya nonaktif, dan id lokal tetap sama untuk rujukan pesanan lama.
        $jemaat = Organisasi::where('siget_id', 3)->first();
        $this->assertFalse($jemaat->aktif);
        $this->assertSame($idLokalJemaat, $jemaat->id);

        // Muncul lagi: aktif kembali.
        $this->sinkron($this->contoh());
        $this->assertTrue(Organisasi::where('siget_id', 3)->value('aktif'));
    }

    public function test_satu_baris_salah_membatalkan_semuanya(): void
    {
        $baris = $this->contoh();
        $baris[] = ['siget_id' => 4, 'nama' => '', 'jenis' => 'jemaat', 'induk_siget_id' => 99];

        try {
            $this->sinkron($baris);
            $this->fail('Seharusnya ditolak.');
        } catch (SinkronOrganisasiGagal $e) {
            $this->assertCount(2, $e->galat); // nama kosong + induk 99 tidak ada
        }
        $this->assertSame(0, Organisasi::count());
    }

    public function test_daftar_kosong_ditolak(): void
    {
        $this->sinkron($this->contoh());
        $this->expectException(SinkronOrganisasiGagal::class);
        $this->sinkron([]);
    }

    public function test_menonaktifkan_banyak_butuh_konfirmasi(): void
    {
        $banyak = [['siget_id' => 1, 'nama' => 'Wilayah 1', 'jenis' => 'wilayah']];
        foreach (range(10, 59) as $i) {
            $banyak[] = ['siget_id' => $i, 'nama' => "Jemaat {$i}", 'jenis' => 'jemaat', 'induk_siget_id' => 1];
        }
        $this->sinkron($banyak);

        try {
            $this->sinkron([$banyak[0]]);
            $this->fail('Seharusnya minta konfirmasi.');
        } catch (SinkronOrganisasiGagal $e) {
            $this->assertTrue($e->perluKonfirmasi);
        }
        $this->assertSame(51, Organisasi::where('aktif', true)->count());

        $this->sinkron([$banyak[0]], paksa: true);
        $this->assertSame(1, Organisasi::where('aktif', true)->count());
    }

    public function test_membaca_csv_excel_dengan_titik_koma_dan_nama_kolom_siget(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'org');
        file_put_contents($path, "\xEF\xBB\xBFid;code;name;type;parent_id;is_active\n1;W1;Wilayah 1;wilayah;;1\n2;K-01;\"Klasis; Rantepao\";klasis;1;0\n");

        $this->sinkron(app(SumberOrganisasi::class)->dariBerkas($path));

        $klasis = Organisasi::where('siget_id', 2)->first();
        $this->assertSame('Klasis; Rantepao', $klasis->nama);
        $this->assertFalse($klasis->aktif);
        $this->assertSame('Wilayah 1', $klasis->induk->nama);
    }

    /** Bentuk jawaban API SIGET yang sebenarnya (lihat SuloOrganisasiApiTest di SIGET). */
    private function apiSiget(): array
    {
        return [
            ['siget_id' => self::KLASIS, 'kode' => 'KLS-001', 'nama' => 'Klasis Rantepao', 'nama_singkat' => null, 'jenis' => 'CLASSIS', 'jenis_nama' => 'Klasis', 'induk_siget_id' => null, 'urutan' => 3, 'status' => 'active', 'aktif' => true],
            ['siget_id' => self::JEMAAT, 'kode' => 'JMT-001', 'nama' => "Jemaat Pao Singki'", 'nama_singkat' => 'Pao Singki', 'jenis' => 'CONGREGATION', 'jenis_nama' => 'Jemaat', 'induk_siget_id' => self::KLASIS, 'urutan' => 1, 'status' => 'inactive', 'aktif' => false],
        ];
    }

    private const KLASIS = '9d1c6f8e-1b2a-4c3d-8e4f-5a6b7c8d9e01';

    private const JEMAAT = '9d1c6f8e-1b2a-4c3d-8e4f-5a6b7c8d9e02';

    private function alamatSiget(): array
    {
        return [[
            'siget_id' => self::JEMAAT, 'nama_penerima' => 'Pdt. Yohanis', 'telepon' => '081234567890', 'alamat' => 'Jl. Pao No. 1',
            'desa' => 'Pao', 'kecamatan' => 'Rantepao', 'kabupaten' => 'Toraja Utara', 'provinsi' => 'Sulawesi Selatan',
            'kode_pos' => '91831', 'sumber' => 'MANUAL', 'diperbarui_pada' => '2026-12-01T10:00:00+08:00',
        ]];
    }

    private array $jawabanApi = [];

    private function fakeApi(array $organisasi, array $alamat): void
    {
        config(['services.siget.url' => 'https://siget.test/api/sulo', 'services.siget.token' => 'rahasia']);
        $pertamaKali = $this->jawabanApi === [];
        $this->jawabanApi = ['organisasi' => $organisasi, 'alamat' => $alamat];
        if ($pertamaKali) {
            Http::fake([
                'siget.test/api/sulo/organisasi/alamat' => fn () => Http::response(['data' => $this->jawabanApi['alamat']]),
                'siget.test/api/sulo/organisasi' => fn () => Http::response(['data' => $this->jawabanApi['organisasi']]),
            ]);
        }
    }

    public function test_perintah_dengan_berkas_json(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'org');
        file_put_contents($path, json_encode(['data' => $this->contoh()]));
        $this->artisan('sulo:sinkron-organisasi', ['berkas' => $path])->assertSuccessful();
        $this->assertSame(3, Organisasi::count());
    }

    public function test_perintah_api_menyalin_organisasi_uuid_dan_alamat(): void
    {
        $this->fakeApi($this->apiSiget(), $this->alamatSiget());

        $this->artisan('sulo:sinkron-organisasi')->expectsOutputToContain('Alamat: 1')->assertSuccessful();

        $jemaat = Organisasi::where('siget_id', self::JEMAAT)->firstOrFail();
        $this->assertSame('Klasis Rantepao', $jemaat->induk->nama);
        $this->assertSame(['congregation', 'Jemaat', 'Pao Singki', 1, 'inactive', false],
            [$jemaat->jenis, $jemaat->jenis_nama, $jemaat->nama_singkat, $jemaat->urutan, $jemaat->status, $jemaat->aktif]);
        $this->assertSame('Jl. Pao No. 1, Pao, Rantepao, Toraja Utara, Sulawesi Selatan, 91831', $jemaat->alamat->lengkap);
        $this->assertSame(1, SinkronOrganisasi::latest('id')->value('jumlah_alamat'));
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer rahasia'));
    }

    public function test_alamat_yang_hilang_di_siget_dihapus_dari_salinan(): void
    {
        $this->fakeApi($this->apiSiget(), $this->alamatSiget());
        $this->artisan('sulo:sinkron-organisasi')->assertSuccessful();
        $this->assertSame(1, AlamatOrganisasi::count());

        $this->fakeApi($this->apiSiget(), []);
        $this->artisan('sulo:sinkron-organisasi')->assertSuccessful();
        $this->assertSame(0, AlamatOrganisasi::count());
    }

    public function test_alamat_untuk_organisasi_yang_belum_ada_ditolak(): void
    {
        $this->sinkron($this->apiSiget());

        $this->expectException(SinkronOrganisasiGagal::class);
        app(SinkronOrganisasiService::class)->jalankanAlamat([['siget_id' => '00000000-0000-0000-0000-000000000000', 'alamat' => 'X']]);
    }

    public function test_status_menentukan_aktif_bila_kolom_aktif_tidak_dikirim(): void
    {
        $baris = array_map(fn ($b) => collect($b)->except('aktif')->all(), $this->apiSiget());
        $this->sinkron($baris);

        $this->assertTrue(Organisasi::where('siget_id', self::KLASIS)->value('aktif'));
        $this->assertFalse(Organisasi::where('siget_id', self::JEMAAT)->value('aktif'));
    }

    public function test_perintah_api_tanpa_alamat_gagal_dengan_pesan(): void
    {
        config(['services.siget.url' => null]);
        $this->artisan('sulo:sinkron-organisasi')->expectsOutputToContain('SIGET_API_URL')->assertFailed();
    }

    public function test_unggah_berkas_dari_halaman_organisasi(): void
    {
        $this->actingAs(User::factory()->peran('admin')->create());
        $csv = UploadedFile::fake()->createWithContent('organisasi.csv', "siget_id,kode,nama,jenis,induk_siget_id\n1,W1,Wilayah 1,wilayah,\n2,K-01,Klasis Rantepao,klasis,1\n");

        Livewire::test(ListOrganisasi::class)
            ->callAction('sinkronBerkas', ['berkas' => $csv])
            ->assertNotified('Data organisasi diperbarui');

        $this->assertSame(2, Organisasi::count());
        $this->get('/admin/organisasi')->assertOk()->assertSee('Klasis Rantepao');
    }

    public function test_petugas_tanpa_izin_sinkron_tidak_melihat_tombol(): void
    {
        $this->actingAs(User::factory()->peran('petugas_pengiriman')->create());

        Livewire::test(ListOrganisasi::class)->assertActionHidden('sinkronBerkas');
    }
}
