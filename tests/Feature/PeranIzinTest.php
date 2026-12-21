<?php

namespace Tests\Feature;

use App\Filament\Resources\Pengguna\Pages\CreatePengguna;
use App\Filament\Resources\Pengguna\Pages\EditPengguna;
use App\Filament\Resources\Pengguna\PenggunaResource;
use App\Filament\Resources\Peran\Pages\EditPeran;
use App\Models\Peran;
use App\Models\User;
use App\Support\Izin;
use Database\Seeders\ContohDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PeranIzinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContohDataSeeder::class);
    }

    public function test_peran_bawaan_terpasang_oleh_migrasi(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(Izin::peranBawaan()), Peran::pluck('kode')->all());
        foreach (Peran::all() as $p) {
            $this->assertEmpty(array_diff($p->izin ?? [], Izin::semua()), "Peran {$p->kode} memuat izin yang tidak dikenal.");
        }
    }

    public function test_akun_tanpa_peran_tidak_bisa_masuk(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }

    public function test_admin_memiliki_semua_izin_termasuk_yang_belum_dipakai(): void
    {
        $admin = User::factory()->peran('admin')->create();
        foreach (Izin::semua() as $izin) {
            $this->assertTrue($admin->can($izin), $izin);
        }
    }

    public function test_petugas_produksi(): void
    {
        $this->actingAs(User::factory()->peran('petugas_produksi')->create());

        foreach (['/admin', '/admin/kalkulator', '/admin/laporan', '/admin/bahan-baku', '/admin/bahan-baku/create', '/admin/strategi-margin', '/admin/perhitungan'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['/admin/pengaturan', '/admin/pengguna', '/admin/peran', '/admin/organisasi', '/admin/strategi-margin/create'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_pembaca_hanya_melihat(): void
    {
        $this->actingAs(User::factory()->peran('pembaca')->create());

        $this->get('/admin/bahan-baku')->assertOk();
        $this->get('/admin/organisasi')->assertOk();
        $this->get('/admin/cetak/laporan.pdf')->assertOk();
        foreach (['/admin/bahan-baku/create', '/admin/kalkulator', '/admin/pengaturan', '/admin/pengguna'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_petugas_pengiriman_tidak_melihat_hpp(): void
    {
        $this->actingAs(User::factory()->peran('petugas_pengiriman')->create());

        $this->get('/admin')->assertOk();
        $this->get('/admin/organisasi')->assertOk();
        foreach (['/admin/bahan-baku', '/admin/perhitungan', '/admin/laporan', '/admin/cetak/laporan.pdf'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_peran_bisa_digabung(): void
    {
        $u = User::factory()->peran('petugas_pesanan', 'petugas_pengiriman')->create();
        $this->assertTrue($u->can('pesanan.catat'));
        $this->assertTrue($u->can('pengiriman.kirim'));
        $this->assertFalse($u->can('pesanan.kunci'));
    }

    public function test_admin_membuat_pengguna_dengan_peran(): void
    {
        $this->actingAs(User::factory()->peran('admin')->create());
        $peran = Peran::where('kode', 'keuangan')->first();

        Livewire::test(CreatePengguna::class)
            ->fillForm(['name' => 'Bendahara', 'email' => 'bendahara@sulo.test', 'password' => 'rahasia-123', 'peran' => [$peran->id]])
            ->call('create')
            ->assertHasNoFormErrors();

        $u = User::where('email', 'bendahara@sulo.test')->firstOrFail();
        $this->assertTrue($u->punyaPeran('keuangan'));
        $this->assertTrue($u->can('invoice.buat'));
    }

    public function test_admin_terakhir_tidak_bisa_dicabut(): void
    {
        $adminLama = User::factory()->peran('admin')->create();
        $pengelola = User::factory()->peran('admin')->create();
        $this->actingAs($pengelola);
        $pembaca = Peran::where('kode', 'pembaca')->value('id');

        // Masih ada admin lain: boleh dicabut.
        Livewire::test(EditPengguna::class, ['record' => $adminLama->getRouteKey()])
            ->fillForm(['peran' => [$pembaca]])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($adminLama->fresh()->punyaPeran('admin'));

        // Kini pengelola satu-satunya admin: aturan menolak pencabutan, dan ia tidak bisa menghapus dirinya.
        $this->assertSame(1, PenggunaResource::jumlahAdmin());
        $this->assertFalse(PenggunaResource::canDelete($pengelola));
    }

    public function test_bukan_admin_tidak_bisa_mengubah_akun_admin(): void
    {
        $admin = User::factory()->peran('admin')->create();
        $pengelola = User::factory()->create();
        $pengelola->peran()->attach(Peran::create(['kode' => 'pengelola_akun', 'nama' => 'Pengelola akun', 'izin' => ['pengguna.kelola']]));
        $this->actingAs($pengelola);

        $this->get('/admin/pengguna')->assertOk();
        $this->get("/admin/pengguna/{$admin->id}/edit")->assertForbidden();
        $this->assertFalse(PenggunaResource::canDelete($admin));
    }

    public function test_hanya_admin_yang_bisa_memberi_peran_admin(): void
    {
        $peranPengelola = Peran::create(['kode' => 'pengelola_akun', 'nama' => 'Pengelola akun', 'izin' => ['pengguna.kelola']]);
        $u = User::factory()->create();
        $u->peran()->attach($peranPengelola);
        $this->actingAs($u);

        Livewire::test(CreatePengguna::class)
            ->fillForm(['name' => 'X', 'email' => 'x@sulo.test', 'password' => 'rahasia-123', 'peran' => [Peran::where('kode', 'admin')->value('id')]])
            ->call('create')
            ->assertHasFormErrors(['peran.0']);

        $this->assertDatabaseMissing('users', ['email' => 'x@sulo.test']);
    }

    public function test_admin_mengubah_izin_peran(): void
    {
        $this->actingAs(User::factory()->peran('admin')->create());
        $peran = Peran::where('kode', 'petugas_pesanan')->first();

        Livewire::test(EditPeran::class, ['record' => $peran->getRouteKey()])
            ->assertFormSet(['izin__pesanan_stola' => ['pesanan.lihat', 'pesanan.catat', 'pesanan.verifikasi'],
                'izin__terbitan_distribusi' => ['katalog.kelola', 'terbitan.lihat', 'terbitan_pesanan.catat', 'terbitan_pesanan.ubah', 'terbitan_pesanan.verifikasi']])
            ->fillForm(['izin__pengiriman' => ['pengiriman.lihat']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertContains('pengiriman.lihat', $peran->fresh()->izin);
        $this->assertContains('pesanan.catat', $peran->fresh()->izin);
    }

    public function test_bukan_admin_tidak_bisa_mengubah_peran(): void
    {
        $peranPengelola = Peran::create(['kode' => 'pengelola_akun', 'nama' => 'Pengelola akun', 'izin' => ['pengguna.kelola']]);
        $u = User::factory()->create();
        $u->peran()->attach($peranPengelola);
        $this->actingAs($u);

        $this->get('/admin/peran')->assertOk();
        $this->get('/admin/peran/create')->assertForbidden();
        Livewire::test(EditPeran::class, ['record' => $peranPengelola->getRouteKey()])
            ->call('save');
        $this->assertSame(['pengguna.kelola'], $peranPengelola->fresh()->izin);
    }

    public function test_perintah_beri_peran(): void
    {
        $u = User::factory()->create(['email' => 'baru@sulo.test']);
        $this->artisan('sulo:beri-peran', ['email' => 'baru@sulo.test', 'peran' => 'admin'])->assertSuccessful();
        $this->assertTrue($u->fresh()->punyaPeran('admin'));
        $this->artisan('sulo:beri-peran', ['email' => 'baru@sulo.test', 'peran' => 'tidak-ada'])->assertFailed();
    }
}
