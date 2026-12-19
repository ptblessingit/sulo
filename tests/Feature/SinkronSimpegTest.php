<?php

namespace Tests\Feature;

use App\Filament\Resources\Organisasi\Pages\ListOrganisasi;
use App\Models\Organisasi;
use App\Models\User;
use App\Services\Organisasi\SumberOrganisasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Sinkron organisasi langsung dari SIMPEG (API baca-saja Data Center, Des 2026). */
class SinkronSimpegTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://simpeg.test/api/v1';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.simpeg.url' => self::URL,
            'services.simpeg.token' => 'token-rahasia',
            'services.simpeg.jeda_ms' => 0,
            'services.simpeg.per_page' => 2,
        ]);
    }

    /** Bentuk jawaban SIMPEG: daftar berhalaman dengan data, links, meta (seperti yang dipakai SIGET). */
    private function unitSimpeg(): array
    {
        return [
            ['id' => 1, 'kode' => 'W2', 'nama' => 'Wilayah 2 Rantepao', 'jenis_unit' => 'wilayah', 'jenis_unit_label' => 'Wilayah', 'induk_id' => null, 'aktif' => true],
            ['id' => 10, 'kode' => 'K-RTP', 'nama' => 'Klasis Rantepao', 'jenis_unit' => 'klasis', 'jenis_unit_label' => 'Klasis', 'induk_id' => 1, 'aktif' => true],
            ['id' => 100, 'kode' => 'J-ELIM', 'nama' => 'Jemaat Elim', 'jenis_unit' => 'jemaat', 'jenis_unit_label' => 'Jemaat', 'induk_id' => 10, 'aktif' => true, 'updated_at' => '2026-12-18T09:00:00+08:00'],
            ['id' => 101, 'kode' => 'CK-ELIM', 'nama' => 'C.K. Elim Atas', 'jenis_unit' => 'cabang_kebaktian', 'jenis_unit_label' => 'Cabang Kebaktian', 'induk_id' => 100, 'aktif' => true],
            ['id' => 102, 'kode' => 'J-LAMA', 'nama' => 'Jemaat Lama', 'jenis_unit' => 'jemaat', 'jenis_unit_label' => 'Jemaat', 'induk_id' => 999, 'aktif' => false],
        ];
    }

    private function fakeSimpeg(?array $unit = null): void
    {
        $unit ??= $this->unitSimpeg();
        Http::fake([
            'simpeg.test/api/v1/organisasi?*' => function (Request $r) use ($unit) {
                parse_str(parse_url($r->url(), PHP_URL_QUERY) ?: '', $q);
                $per = (int) ($q['per_page'] ?? 2);
                $hal = (int) ($q['page'] ?? 1);
                $akhir = (int) ceil(count($unit) / $per);

                return Http::response(['data' => array_slice($unit, ($hal - 1) * $per, $per), 'links' => ['next' => $hal < $akhir ? 'x' : null], 'meta' => ['current_page' => $hal, 'last_page' => $akhir]]);
            },
        ]);
    }

    public function test_menyalin_semua_halaman_dengan_token_di_header_dan_uid_tetap(): void
    {
        config(['services.simpeg.jenis.cabang_kebaktian' => 'branch_congregation']);
        $this->fakeSimpeg();

        $this->artisan('sulo:sinkron-organisasi')
            ->expectsOutputToContain('Induk 999 untuk Jemaat Lama tidak ada di daftar SIMPEG')
            ->expectsOutputToContain('Organisasi (simpeg): 5 dibaca, 5 baru')
            ->assertSuccessful();

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer token-rahasia') && ! str_contains($r->url(), 'token-rahasia'));

        $elim = Organisasi::where('simpeg_id', '100')->firstOrFail();
        $this->assertSame(SumberOrganisasi::uidSimpeg(100), $elim->uid);
        $this->assertSame(['congregation', 'Jemaat', 'J-ELIM', 'Klasis Rantepao', 'Wilayah 2 Rantepao'], [$elim->jenis, $elim->jenis_nama, $elim->kode, $elim->klasis()->nama, $elim->wilayah()->nama]);
        $ck = Organisasi::where('simpeg_id', '101')->first();
        $this->assertSame('branch_congregation', $ck->jenis);
        $this->assertSame('Klasis Rantepao', $ck->klasis()->nama, 'C.K. ikut klasis Jemaat induknya.');
        $lama = Organisasi::where('simpeg_id', '102')->first();
        $this->assertFalse($lama->aktif);
        $this->assertNull($lama->induk_id);

        // Sinkron ulang: uid sama, tidak ada baris baru.
        $this->artisan('sulo:sinkron-organisasi')->expectsOutputToContain('0 baru, 0 diubah')->assertSuccessful();
        $this->assertSame(5, Organisasi::count());
    }

    public function test_uid_simpeg_selalu_sama(): void
    {
        $this->assertSame(SumberOrganisasi::uidSimpeg(100), SumberOrganisasi::uidSimpeg('100'));
        $this->assertNotSame(SumberOrganisasi::uidSimpeg(100), SumberOrganisasi::uidSimpeg(101));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-/', SumberOrganisasi::uidSimpeg(1));
    }

    public function test_token_ditolak_memberi_pesan_jelas(): void
    {
        Http::fake(['simpeg.test/*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        $this->artisan('sulo:sinkron-organisasi')->expectsOutputToContain('SIMPEG menolak token (401)')->assertFailed();
        $this->assertSame(0, Organisasi::count());
    }

    public function test_batas_permintaan_dicoba_ulang_sekali(): void
    {
        $kali = 0;
        Http::fake(['simpeg.test/*' => function () use (&$kali) {
            return ++$kali === 1
                ? Http::response([], 429, ['Retry-After' => '1'])
                : Http::response(['data' => [['id' => 1, 'nama' => 'Wilayah 1', 'jenis_unit' => 'wilayah', 'aktif' => true]], 'meta' => ['last_page' => 1]]);
        }]);

        $this->artisan('sulo:sinkron-organisasi')->assertSuccessful();
        $this->assertSame(2, $kali);
    }

    public function test_tanpa_pengaturan_simpeg_memakai_siget_bila_ada(): void
    {
        config(['services.simpeg.token' => null, 'services.siget.url' => null]);
        $this->artisan('sulo:sinkron-organisasi')->expectsOutputToContain('SIGET_API_URL')->assertFailed();
        $this->artisan('sulo:sinkron-organisasi', ['--dari' => 'simpeg'])->expectsOutputToContain('SIMPEG belum diatur')->assertFailed();
    }

    public function test_uji_simpeg_sesuai_petunjuk_data_center(): void
    {
        Http::fake([
            'simpeg.test/api/v1/organisasi/pohon' => Http::response(['data' => [['id' => 1, 'nama' => 'Wilayah 1', 'jenis_unit' => 'wilayah', 'anak' => [['id' => 10, 'nama' => 'Klasis A', 'jenis_unit' => 'klasis']]]]]),
            'simpeg.test/api/v1/pendeta' => Http::response(['message' => 'Forbidden'], 403),
            'simpeg.test/api/v1/organisasi/jenis-unit' => Http::response(['data' => [['kode' => 'jemaat', 'label' => 'Jemaat'], ['kode' => 'ck', 'label' => 'Cabang Kebaktian'], ['kode' => 'pos', 'label' => 'Pos Pelayanan']]]),
        ]);

        $this->artisan('sulo:uji-simpeg')
            ->expectsOutputToContain('[LULUS] 1. GET /organisasi/pohon → 200')
            ->expectsOutputToContain('[LULUS] 2. GET /pendeta → 403')
            ->expectsTable(['Kode SIMPEG', 'Label', 'Jenis di SULO'], [['jemaat', 'Jemaat', 'congregation'], ['ck', 'Cabang Kebaktian', 'branch_congregation'], ['pos', 'Pos Pelayanan', '(tidak dipetakan)']])
            ->expectsOutputToContain('semua uji lulus')
            ->assertSuccessful();
    }

    public function test_uji_simpeg_gagal_bila_ada_kolom_terlarang_atau_pendeta_terbuka(): void
    {
        Http::fake([
            'simpeg.test/api/v1/organisasi/pohon' => Http::response(['data' => [['id' => 1, 'nama' => 'Jemaat A', 'alamat' => 'Jl. X', 'jumlah_kk' => 40]]]),
            'simpeg.test/api/v1/pendeta' => Http::response(['data' => []]),
            'simpeg.test/api/v1/organisasi/jenis-unit' => Http::response(['data' => []]),
        ]);

        $this->artisan('sulo:uji-simpeg')
            ->expectsOutputToContain('KOLOM TERLARANG: alamat, jumlah_kk')
            ->expectsOutputToContain('[GAGAL] 2. GET /pendeta → 200')
            ->assertFailed();
    }

    public function test_tombol_sinkron_simpeg_di_layar_organisasi(): void
    {
        $this->fakeSimpeg();
        $this->actingAs(User::factory()->peran('admin')->create());

        Livewire::test(ListOrganisasi::class)
            ->assertActionVisible('sinkronSimpeg')
            ->assertActionHidden('sinkronApi')
            ->callAction('sinkronSimpeg')
            ->assertNotified('Data organisasi diperbarui');
        $this->assertSame(5, Organisasi::count());

        config(['services.simpeg.token' => null]);
        Livewire::test(ListOrganisasi::class)->assertActionHidden('sinkronSimpeg');
    }
}
