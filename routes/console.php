<?php

use App\Models\Peran;
use App\Models\User;
use App\Services\Organisasi\SinkronOrganisasiGagal;
use App\Services\Organisasi\SinkronOrganisasiService;
use App\Services\Organisasi\SumberOrganisasi;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('sulo:sinkron-organisasi {berkas? : Berkas ekspor (CSV/JSON); kosongkan untuk memakai API} {--dari= : simpeg atau siget; bawaan simpeg bila SIMPEG sudah diatur} {--paksa : Lanjutkan walau banyak organisasi akan dinonaktifkan}', function (SinkronOrganisasiService $sinkron, SumberOrganisasi $sumber) {
    $berkas = $this->argument('berkas');
    $dari = $berkas ? 'berkas' : ($this->option('dari') ?: (SumberOrganisasi::simpegSiap() ? 'simpeg' : 'siget'));
    if (! in_array($dari, ['berkas', 'simpeg', 'siget'], true)) {
        $this->error('Sumber tidak dikenal: '.$dari.'. Pilihan: simpeg, siget.');

        return 1;
    }

    try {
        $baris = match ($dari) {
            'berkas' => $sumber->dariBerkas($berkas),
            'simpeg' => $sumber->dariSimpeg(),
            'siget' => $sumber->dariApi(),
        };
        $hasil = $sinkron->jalankan($baris, $dari === 'berkas' ? 'berkas: '.basename($berkas) : $dari, paksa: (bool) $this->option('paksa'));
    } catch (SinkronOrganisasiGagal $e) {
        foreach ($e->galat as $g) {
            $this->error($g);
        }

        return 1;
    }

    foreach ($sumber->peringatan as $p) {
        $this->warn($p);
    }
    $this->info("Organisasi ({$dari}): {$hasil->jumlah_baris} dibaca, {$hasil->jumlah_baru} baru, {$hasil->jumlah_diubah} diubah, {$hasil->jumlah_dinonaktifkan} dinonaktifkan.");

    // Alamat hanya tersedia di API SIGET. SIMPEG tidak memberikan alamat.
    if ($dari === 'siget') {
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
})->purpose('Menyalin data organisasi dari SIMPEG (atau API SIGET / berkas ekspor)');

Artisan::command('sulo:uji-simpeg', function (SumberOrganisasi $sumber) {
    $terlarang = ['alamat', 'address', 'telepon', 'phone', 'hp', 'email', 'kontak', 'jumlah_kk', 'kk', 'jumlah_jiwa', 'jiwa', 'kuota', 'kuota_pindan', 'pindan', 'nik', 'nip'];
    $kunci = function (mixed $data, array &$kumpul) use (&$kunci): void {
        if (! is_array($data)) {
            return;
        }
        foreach ($data as $k => $v) {
            if (is_string($k)) {
                $kumpul[$k] = true;
            }
            $kunci($v, $kumpul);
        }
    };
    $lulus = true;
    $this->info('Uji akses SIMPEG untuk SULO — '.now()->timezone('Asia/Makassar')->format('d/m/Y H:i').' WITA');
    $this->line('Alamat dasar: '.config('services.simpeg.url').' (token lewat header Authorization, tidak di URL)');

    try {
        $pohon = $sumber->mintaSimpeg('organisasi/pohon');
        $ditemukan = [];
        $kunci($pohon->json(), $ditemukan);
        $bocor = array_values(array_intersect(array_map('strtolower', array_keys($ditemukan)), $terlarang));
        $ok = $pohon->successful() && $bocor === [];
        $lulus = $lulus && $ok;
        $this->line(($ok ? '[LULUS] ' : '[GAGAL] ').'1. GET /organisasi/pohon → '.$pohon->status().'; kolom: '.implode(', ', array_keys($ditemukan)).($bocor ? ' — KOLOM TERLARANG: '.implode(', ', $bocor) : ''));

        usleep(1100000);
        $pendeta = $sumber->mintaSimpeg('pendeta');
        $ok = $pendeta->status() === 403;
        $lulus = $lulus && $ok;
        $this->line(($ok ? '[LULUS] ' : '[GAGAL] ').'2. GET /pendeta → '.$pendeta->status().' (diharapkan 403)');

        usleep(1100000);
        $jenis = $sumber->mintaSimpeg('organisasi/jenis-unit');
        $this->line(($jenis->successful() ? '[INFO]  ' : '[GAGAL] ').'3. GET /organisasi/jenis-unit → '.$jenis->status());
        $lulus = $lulus && $jenis->successful();
        $daftar = $jenis->json('data') ?? $jenis->json() ?? [];
        $baris = [];
        foreach ((array) $daftar as $k => $j) {
            $kode = is_array($j) ? (string) ($j['kode'] ?? $j['code'] ?? $j['jenis_unit'] ?? $j['value'] ?? '') : (is_string($k) ? $k : (string) $j);
            $label = is_array($j) ? (string) ($j['label'] ?? $j['nama'] ?? $j['jenis_unit_label'] ?? '') : (is_string($j) ? $j : '');
            $peta = SumberOrganisasi::jenisDariSimpeg(mb_strtolower($kode));
            $baris[] = [$kode, $label, $peta === mb_strtolower($kode) ? '(tidak dipetakan)' : $peta];
        }
        if ($baris) {
            $this->table(['Kode SIMPEG', 'Label', 'Jenis di SULO'], $baris);
            $this->line('Jemaat, C.K., dan T.K. harus terpetakan ke congregation, branch_congregation, worship_place. Koreksi lewat SIMPEG_JENIS di .env.');
        }
    } catch (SinkronOrganisasiGagal $e) {
        foreach ($e->galat as $g) {
            $this->error($g);
        }

        return 1;
    }

    $this->newLine();
    $lulus ? $this->info('Hasil: semua uji lulus. Kirim ringkasan ini ke Data Center.') : $this->error('Hasil: ada uji yang gagal. Kirim ringkasan ini ke Data Center.');

    return $lulus ? 0 : 1;
})->purpose('Menguji akses API SIMPEG (cakupan data dan penolakan 403) sesuai petunjuk Data Center');

// Sinkron organisasi dari SIMPEG sekali sehari (perlu cron `php artisan schedule:run` tiap menit di server).
Schedule::command('sulo:sinkron-organisasi --dari=simpeg')->dailyAt('02:17')->timezone('Asia/Makassar')
    ->withoutOverlapping()->when(fn () => SumberOrganisasi::simpegSiap());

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
