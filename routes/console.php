<?php

use App\Models\Peran;
use App\Models\User;
use App\Services\Organisasi\SinkronOrganisasiGagal;
use App\Services\Organisasi\SinkronOrganisasiService;
use App\Services\Organisasi\SumberOrganisasi;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('sulo:sinkron-organisasi {berkas? : Berkas ekspor SIGET (CSV/JSON); kosongkan untuk memakai API SIGET (organisasi dan alamat)} {--paksa : Lanjutkan walau banyak organisasi akan dinonaktifkan}', function (SinkronOrganisasiService $sinkron, SumberOrganisasi $sumber) {
    $berkas = $this->argument('berkas');
    try {
        $baris = $berkas ? $sumber->dariBerkas($berkas) : $sumber->dariApi();
        $hasil = $sinkron->jalankan($baris, $berkas ? 'berkas: '.basename($berkas) : 'api', paksa: (bool) $this->option('paksa'));
    } catch (SinkronOrganisasiGagal $e) {
        foreach ($e->galat as $g) {
            $this->error($g);
        }

        return 1;
    }

    $this->info("Organisasi: {$hasil->jumlah_baris} dibaca, {$hasil->jumlah_baru} baru, {$hasil->jumlah_diubah} diubah, {$hasil->jumlah_dinonaktifkan} dinonaktifkan.");

    if (! $berkas) {
        try {
            $jumlah = $sinkron->jalankanAlamat($sumber->alamatDariApi(), $hasil);
        } catch (SinkronOrganisasiGagal $e) {
            $this->warn('Organisasi sudah diperbarui, tetapi alamat gagal disalin:');
            foreach ($e->galat as $g) {
                $this->error($g);
            }

            return 1;
        }
        $this->info("Alamat: {$jumlah} organisasi punya alamat.");
    }

    return 0;
})->purpose('Menyalin data organisasi dari SIGET');

Artisan::command('sulo:beri-peran {email} {peran : Kode peran, mis. admin}', function () {
    $user = User::where('email', $this->argument('email'))->first();
    Peran::pasangBawaan();
    $peran = Peran::where('kode', $this->argument('peran'))->first();
    if (! $user || ! $peran) {
        $this->error(! $user ? 'Pengguna tidak ditemukan.' : 'Peran tidak dikenal. Pilihan: '.Peran::pluck('kode')->implode(', '));

        return 1;
    }
    $user->peran()->syncWithoutDetaching([$peran->id]);
    $this->info("{$user->email} sekarang memiliki peran {$peran->nama}.");

    return 0;
})->purpose('Memberi peran ke pengguna (mis. untuk admin pertama atau pemulihan akses)');
