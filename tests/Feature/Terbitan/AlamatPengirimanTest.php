<?php

namespace Tests\Feature\Terbitan;

use App\Filament\Resources\Terbitan\AlamatPengirimanResource as R;
use App\Filament\Resources\Terbitan\Pages\ListAlamatPengiriman;
use App\Models\AlamatOrganisasi;
use App\Models\Organisasi;
use App\Models\Publication;
use App\Models\PublicationEdition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AlamatPengirimanTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Organisasi> */
    private array $o = [];

    protected function setUp(): void
    {
        parent::setUp();
        $buat = function (string $k, string $nama, string $jenis, ?string $induk = null) {
            $this->o[$k] = Organisasi::create(['uid' => (string) Str::uuid(), 'nama' => $nama, 'jenis' => $jenis,
                'induk_id' => $induk ? $this->o[$induk]->id : null, 'aktif' => true]);
        };
        $buat('w', 'Wilayah 1', 'region');
        $buat('k', 'Klasis Rantepao', 'classis', 'w');
        $buat('elim', 'Jemaat Elim', 'congregation', 'k');
        $buat('ck', "C.K. Ba'tan", 'branch_congregation', 'elim');
        $buat('tk', 'T.K. Pomala', 'worship_place', 'elim');
        $buat('sion', 'Jemaat Sion', 'congregation', 'k');
        AlamatOrganisasi::create(['organisasi_id' => $this->o['elim']->id, 'alamat' => 'Jl. Elim 1, Lembang Tallunglipu', 'nama_penerima' => 'Majelis Elim', 'telepon' => '0811']);
        AlamatOrganisasi::create(['organisasi_id' => $this->o['ck']->id, 'alamat' => "Gereja Toraja CK. Ba'tan", 'sumber' => 'SIGET_LAMA']);
        $p = Publication::create(['code' => 'MJ', 'name' => 'MJ', 'cycle_type' => 'ANNUAL']);
        $e = PublicationEdition::create(['publication_id' => $p->id, 'year' => 2027, 'sequence' => 1, 'code' => 'MJ-2027', 'name' => 'MJ 2027']);
        foreach (['elim', 'ck', 'tk', 'sion'] as $k) {
            $e->orders()->create(['organization_id' => $this->o[$k]->uid, 'quantity' => 3,
                'metadata' => $k === 'sion' ? ['public_order' => ['contact_name' => 'Pak Sion', 'contact_phone' => '0813', 'delivery_address' => 'Dusun Sion, Desa Makale']] : null]);
        }
    }

    public function test_kelengkapan_dihitung_otomatis(): void
    {
        $this->assertSame(AlamatOrganisasi::NAMA, AlamatOrganisasi::hitungKelengkapan("Gereja Toraja CK. Ba'tan", ["C.K. Ba'tan"]));
        $this->assertSame(AlamatOrganisasi::NAMA, AlamatOrganisasi::hitungKelengkapan('Gereja Toraja Jemaat Kapipe', ['Jemaat Kapipe']));
        $this->assertSame(AlamatOrganisasi::LENGKAP, AlamatOrganisasi::hitungKelengkapan('Desa Salulemo, Kec. Baebunta', ['Jemaat Gloria Mariri']));
        $this->assertSame(AlamatOrganisasi::KOSONG, AlamatOrganisasi::hitungKelengkapan('  ', []));
        $this->assertSame([AlamatOrganisasi::LENGKAP, AlamatOrganisasi::NAMA], [$this->o['elim']->alamat()->value('kelengkapan'), $this->o['ck']->alamat()->value('kelengkapan')]);
        // Nama gereja + desa diisi = lengkap.
        $a = $this->o['ck']->alamat()->first();
        $a->update(['desa' => 'Balabatu']);
        $this->assertSame(AlamatOrganisasi::LENGKAP, $a->fresh()->kelengkapan);
    }

    public function test_halaman_ringkasan_tab_dan_ubah_alamat(): void
    {
        $this->actingAs(User::factory()->peran('petugas_terbitan')->create());
        $lw = Livewire::test(ListAlamatPengiriman::class);
        $this->assertSame(['total' => 4, 'lengkap' => 1, 'nama' => 1, 'kosong' => 2, 'induk' => 0, 'lingkup' => null], $lw->instance()->hitung());
        $lw->assertSee('Siap dikirim')->assertSee('Hanya nama gereja')->assertSee('Belum ada alamat')
            ->set('activeTab', 'perlu')->assertCanSeeTableRecords([$this->o['ck'], $this->o['tk'], $this->o['sion']])->assertCanNotSeeTableRecords([$this->o['elim']]);

        // C.K. dititip ke Jemaat induk: alamat tidak wajib, status "Lewat Jemaat induk".
        $lw->callTableAction('ubah', $this->o['ck'], ['lewat_induk' => true, 'alamat' => "Gereja Toraja CK. Ba'tan"])->assertHasNoTableActionErrors()->assertNotified();
        $this->assertTrue((bool) $this->o['ck']->alamat()->value('lewat_induk'));
        $lw->set('activeTab', 'induk')->assertCanSeeTableRecords([$this->o['ck']])->assertSee('Dititip ke Jemaat Elim');

        // T.K. tidak dititip: alamat wajib.
        $lw->set('activeTab', 'semua')
            ->callTableAction('ubah', $this->o['tk'], ['lewat_induk' => false, 'alamat' => ''])->assertHasTableActionErrors(['alamat' => 'required'])->unmountAction()
            ->callTableAction('ubah', $this->o['tk'], ['lewat_induk' => false, 'alamat' => 'Dusun Pomala', 'kabupaten' => 'Luwu Timur'])->assertHasNoTableActionErrors();
        $a = $this->o['tk']->alamat()->first();
        $this->assertSame(['Dusun Pomala', 'Luwu Timur', 'SULO', AlamatOrganisasi::LENGKAP, false], [$a->alamat, $a->kabupaten, $a->sumber, $a->kelengkapan, $a->lewat_induk]);

        // Jemaat (bukan cabang) tidak bisa "lewat induk".
        R::simpan($this->o['elim']->fresh('alamat'), ['alamat' => 'Jl. Elim 1, Lembang Tallunglipu', 'nama_penerima' => 'Majelis Elim', 'telepon' => '0811', 'lewat_induk' => true]);
        $this->assertFalse((bool) $this->o['elim']->alamat()->value('lewat_induk'));
        $this->assertNull(AlamatOrganisasi::where('organisasi_id', $this->o['elim']->id)->where('sumber', 'SULO')->first()); // tidak berubah: sumber tetap
    }

    public function test_saran_dari_formulir_dan_jemaat_induk(): void
    {
        $sion = $this->o['sion']->fresh(['alamat', 'induk.alamat']);
        $this->assertSame(['nama_penerima' => 'Pak Sion', 'telepon' => '0813', 'alamat' => 'Dusun Sion, Desa Makale', 'lewat_induk' => false], R::isiAwal($sion));
        $this->assertSame('formulir pesanan', R::saran($sion)['dari']);
        $tk = $this->o['tk']->fresh(['alamat', 'induk.alamat']);
        $this->assertSame(['Jemaat induk', 'Jl. Elim 1, Lembang Tallunglipu'], [R::saran($tk)['dari'], R::saran($tk)['alamat']]);

        $this->actingAs(User::factory()->peran('petugas_terbitan')->create());
        Livewire::test(ListAlamatPengiriman::class)
            ->mountTableAction('ubah', $this->o['tk'])->assertMountedActionModalSee('Saran dari Jemaat induk: Jl. Elim 1')
            ->callMountedTableAction()->assertHasTableActionErrors(['alamat' => 'required']);
    }

    public function test_izin(): void
    {
        $this->actingAs(User::factory()->peran('keuangan')->create());
        Livewire::test(ListAlamatPengiriman::class)->assertTableActionHidden('ubah', $this->o['elim']);
        $this->actingAs(User::factory()->peran('petugas_pengiriman')->create());
        Livewire::test(ListAlamatPengiriman::class)->assertTableActionVisible('ubah', $this->o['elim']);
    }
}
