<?php

namespace App\Services\Organisasi;

use App\Models\AlamatOrganisasi;
use App\Models\Organisasi;
use App\Models\SinkronOrganisasi;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menyalin data organisasi dari SIGET ke SULO.
 *
 * Masukan adalah daftar LENGKAP organisasi (bukan hanya yang berubah):
 * - baris baru dibuat, baris lama diperbarui berdasarkan `siget_id`;
 * - organisasi yang tidak ada lagi di daftar dinonaktifkan, tidak dihapus;
 * - bila satu baris saja tidak valid, tidak ada yang disimpan.
 */
class SinkronOrganisasiService
{
    /** Batas aman: menonaktifkan lebih dari bagian ini dari organisasi aktif butuh konfirmasi. */
    public const BATAS_NONAKTIF = 0.2;

    /** Nama kolom dari SIGET yang diterima, dipetakan ke kolom SULO. */
    private const ALIAS = [
        'siget_id' => ['siget_id', 'id'],
        'kode' => ['kode', 'code'],
        'nama' => ['nama', 'name', 'official_name'],
        'nama_singkat' => ['nama_singkat', 'short_name'],
        'jenis' => ['jenis', 'type', 'organization_type'],
        'jenis_nama' => ['jenis_nama', 'type_name'],
        'induk_siget_id' => ['induk_siget_id', 'parent_id'],
        'urutan' => ['urutan', 'sort_order'],
        'status' => ['status'],
        'aktif' => ['aktif', 'is_active', 'active'],
    ];

    /** Kolom alamat dari API SIGET (`/organisasi/alamat`). */
    private const KOLOM_ALAMAT = ['nama_penerima', 'telepon', 'alamat', 'desa', 'kecamatan', 'kabupaten', 'provinsi', 'kode_pos', 'sumber'];

    /**
     * @param  iterable<array<string, mixed>>  $baris
     *
     * @throws SinkronOrganisasiGagal
     */
    public function jalankan(iterable $baris, string $sumber, ?User $user = null, bool $paksa = false): SinkronOrganisasi
    {
        $data = $this->periksa($baris);

        return DB::transaction(function () use ($data, $sumber, $user, $paksa) {
            $now = now();
            $ada = Organisasi::lockForUpdate()->get()->keyBy('siget_id');
            $baru = $diubah = 0;

            foreach ($data as $id => $d) {
                $nilai = collect($d)->only(['kode', 'nama', 'nama_singkat', 'jenis', 'jenis_nama', 'induk_siget_id', 'urutan', 'status', 'aktif'])->all();
                $org = $ada->get($id);
                if (! $org) {
                    $ada[$id] = Organisasi::create(['siget_id' => $id, ...$nilai, 'disinkron_pada' => $now]);
                    $baru++;

                    continue;
                }
                $org->fill($nilai);
                if ($org->isDirty()) {
                    $diubah++;
                }
                $org->disinkron_pada = $now;
                $org->save();
            }

            // Induk diisi setelah semua baris ada, karena urutan di berkas bisa acak.
            foreach ($data as $id => $d) {
                $org = $ada[$id];
                $indukId = $d['induk_siget_id'] ? $ada[$d['induk_siget_id']]->id : null;
                if ($org->induk_id !== $indukId) {
                    $org->update(['induk_id' => $indukId]);
                }
            }

            $hilang = $ada->filter(fn (Organisasi $o) => $o->aktif && ! isset($data[$o->siget_id]));
            $jumlahAktif = $ada->filter(fn (Organisasi $o) => $o->aktif)->count();
            if (! $paksa && $hilang->count() > 10 && $hilang->count() > $jumlahAktif * self::BATAS_NONAKTIF) {
                throw new SinkronOrganisasiGagal([sprintf(
                    'Sinkronisasi ini akan menonaktifkan %d dari %d organisasi aktif. Periksa apakah berkasnya lengkap; bila memang benar, ulangi dengan konfirmasi.',
                    $hilang->count(), $jumlahAktif,
                )], perluKonfirmasi: true);
            }
            foreach ($hilang as $o) {
                $o->update(['aktif' => false, 'disinkron_pada' => $now]);
            }

            return SinkronOrganisasi::create([
                'sumber' => $sumber,
                'jumlah_baris' => count($data),
                'jumlah_baru' => $baru,
                'jumlah_diubah' => $diubah,
                'jumlah_dinonaktifkan' => $hilang->count(),
                'user_id' => $user?->id,
            ]);
        });
    }

    /**
     * @param  iterable<array<string, mixed>>  $baris
     * @return array<int, array{kode: ?string, nama: string, jenis: string, induk_siget_id: ?int, aktif: bool}>
     *
     * @throws SinkronOrganisasiGagal
     */
    private function periksa(iterable $baris): array
    {
        $data = [];
        $galat = [];
        $no = 0;

        foreach ($baris as $mentah) {
            $no++;
            $b = $this->normalkan((array) $mentah);
            $id = $this->idSiget($b['siget_id']);
            $induk = blank($b['induk_siget_id']) ? null : $this->idSiget($b['induk_siget_id']);

            if ($id === false) {
                $galat[] = "Baris {$no}: id organisasi SIGET tidak valid.";

                continue;
            }
            if (isset($data[$id])) {
                $galat[] = "Baris {$no}: id {$id} muncul lebih dari sekali.";

                continue;
            }
            if (blank($b['nama'])) {
                $galat[] = "Baris {$no} (id {$id}): nama kosong.";
            }
            if (blank($b['jenis'])) {
                $galat[] = "Baris {$no} (id {$id}): jenis kosong.";
            }
            if ($induk === false) {
                $galat[] = "Baris {$no} (id {$id}): id induk tidak valid.";
            } elseif ($induk === $id) {
                $galat[] = "Baris {$no} (id {$id}): organisasi tidak bisa menjadi induk dirinya sendiri.";
            }

            $urutan = blank($b['urutan']) ? null : filter_var($b['urutan'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($urutan === false) {
                $galat[] = "Baris {$no} (id {$id}): urutan tidak valid.";
            }
            $status = blank($b['status']) ? null : mb_strtolower(trim((string) $b['status']));

            $data[$id] = [
                'kode' => blank($b['kode']) ? null : trim((string) $b['kode']),
                'nama' => trim((string) $b['nama']),
                'nama_singkat' => blank($b['nama_singkat']) ? null : trim((string) $b['nama_singkat']),
                'jenis' => mb_strtolower(trim((string) $b['jenis'])),
                'jenis_nama' => blank($b['jenis_nama']) ? null : trim((string) $b['jenis_nama']),
                'induk_siget_id' => $induk ?: null,
                'urutan' => $urutan === false ? null : $urutan,
                'status' => $status,
                // Bila SIGET tidak mengirim `aktif`, status 'active' yang menentukan.
                'aktif' => ! blank($b['aktif']) ? filter_var($b['aktif'], FILTER_VALIDATE_BOOL) : ($status === null || $status === 'active'),
            ];
        }

        if ($no === 0) {
            $galat[] = 'Sumber tidak berisi organisasi sama sekali. Tidak ada yang diubah.';
        }
        foreach ($data as $id => $d) {
            if ($d['induk_siget_id'] && ! isset($data[$d['induk_siget_id']])) {
                $galat[] = "Organisasi id {$id} menunjuk induk id {$d['induk_siget_id']} yang tidak ada di daftar.";
            }
        }

        if ($galat) {
            throw new SinkronOrganisasiGagal($galat);
        }

        return $data;
    }

    /** Id organisasi SIGET: UUID (atau angka pada data lama). False bila tidak valid. */
    private function idSiget(mixed $nilai): string|false
    {
        $nilai = trim((string) $nilai);

        return preg_match('/^[A-Za-z0-9-]{1,64}$/', $nilai) ? $nilai : false;
    }

    /**
     * Menyalin alamat organisasi dari SIGET. Masukan adalah daftar LENGKAP:
     * alamat organisasi yang tidak ada lagi di daftar dihapus dari salinan.
     * Organisasi harus sudah disinkronkan lebih dulu.
     *
     * @param  iterable<array<string, mixed>>  $baris
     *
     * @throws SinkronOrganisasiGagal
     */
    public function jalankanAlamat(iterable $baris, ?SinkronOrganisasi $catatan = null): int
    {
        $organisasi = Organisasi::pluck('id', 'siget_id');
        $data = [];
        $galat = [];
        $no = 0;

        foreach ($baris as $mentah) {
            $no++;
            $b = array_change_key_case((array) $mentah);
            $id = $this->idSiget($b['siget_id'] ?? $b['organization_id'] ?? '');
            if ($id === false) {
                $galat[] = "Alamat baris {$no}: id organisasi SIGET tidak valid.";

                continue;
            }
            if (! isset($organisasi[$id])) {
                $galat[] = "Alamat baris {$no}: organisasi {$id} belum ada di SULO. Sinkronkan organisasi lebih dulu.";

                continue;
            }
            $nilai = [];
            foreach (self::KOLOM_ALAMAT as $k) {
                $nilai[$k] = blank($b[$k] ?? null) ? null : trim((string) $b[$k]);
            }
            $nilai['diperbarui_siget_pada'] = blank($b['diperbarui_pada'] ?? null) ? null : Carbon::parse($b['diperbarui_pada']);
            $data[$organisasi[$id]] = $nilai;
        }

        if ($galat) {
            throw new SinkronOrganisasiGagal($galat);
        }

        return DB::transaction(function () use ($data, $catatan) {
            $now = now();
            foreach ($data as $organisasiId => $nilai) {
                AlamatOrganisasi::updateOrCreate(['organisasi_id' => $organisasiId], [...$nilai, 'disinkron_pada' => $now]);
            }
            AlamatOrganisasi::whereNotIn('organisasi_id', array_keys($data))->delete();
            $catatan?->update(['jumlah_alamat' => count($data)]);

            return count($data);
        });
    }

    /** @return array<string, mixed> */
    private function normalkan(array $b): array
    {
        $b = array_change_key_case(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $b));
        $hasil = [];
        foreach (self::ALIAS as $kolom => $nama) {
            $hasil[$kolom] = null;
            foreach ($nama as $n) {
                if (array_key_exists($n, $b) && ! blank($b[$n])) {
                    $hasil[$kolom] = $b[$n];
                    break;
                }
            }
        }

        return $hasil;
    }
}
