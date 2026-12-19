<?php

namespace App\Services\Organisasi;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

/**
 * Membaca daftar organisasi dari berkas ekspor SIGET (CSV atau JSON) atau dari API SIGET
 * (`{SIGET_API_URL}/organisasi` dan `/organisasi/alamat`, mis. SIGET_API_URL=https://siget.example/api/sulo).
 *
 * Kolom yang dipakai: uid (atau id), kode, nama, jenis, induk_uid (atau parent_id), aktif.
 * JSON boleh berupa daftar langsung atau objek dengan kunci `data`.
 */
class SumberOrganisasi
{
    /** Ruang nama UUID v5 untuk organisasi SIMPEG. Jangan diubah: semua `uid` dan pesanan bergantung padanya. */
    public const NAMESPACE_SIMPEG = '6f1c2a3e-8b4d-5e6f-9a0b-1c2d3e4f5a6b';

    /** Peringatan dari pembacaan terakhir (mis. induk yang tidak ada di daftar). @var list<string> */
    public array $peringatan = [];

    /** UID tetap untuk satu id SIMPEG. */
    public static function uidSimpeg(string|int $simpegId): string
    {
        return Uuid::uuid5(self::NAMESPACE_SIMPEG, 'simpeg:organisasi:'.$simpegId)->toString();
    }

    public static function simpegSiap(): bool
    {
        return filled(config('services.simpeg.url')) && filled(config('services.simpeg.token'));
    }

    /**
     * Daftar LENGKAP unit dari SIMPEG (`GET /organisasi`, berhalaman), sudah dipetakan ke kolom SULO.
     * Token dikirim di header Authorization, tidak pernah di URL. Jeda antarhalaman menjaga
     * batas SIMPEG 60 permintaan per menit.
     *
     * @return list<array<string, mixed>>
     */
    public function dariSimpeg(): array
    {
        $this->peringatan = [];
        $hasil = [];
        $halaman = 1;
        $jeda = (int) config('services.simpeg.jeda_ms', 1100);

        do {
            if ($halaman > 1 && $jeda > 0) {
                usleep($jeda * 1000);
            }
            $respons = $this->getSimpeg('organisasi', ['page' => $halaman, 'per_page' => (int) config('services.simpeg.per_page', 100)]);
            $data = $respons->json('data');
            if (! is_array($data)) {
                throw new SinkronOrganisasiGagal(['Jawaban SIMPEG tidak berisi daftar organisasi (kunci "data").']);
            }
            foreach ($data as $unit) {
                if (is_array($unit)) {
                    $hasil[] = $this->petakanSimpeg($unit);
                }
            }
            $terakhir = (int) ($respons->json('meta.last_page') ?? 0);
            $lanjut = $terakhir > 0 ? $halaman < $terakhir : filled($respons->json('links.next'));
            $halaman++;
        } while ($lanjut && $halaman <= 500);

        // Induk yang tidak ikut di daftar (mis. sudah dihapus di SIMPEG) dilepas,
        // supaya satu rujukan rusak tidak menggagalkan seluruh sinkronisasi.
        $ada = array_flip(array_column($hasil, 'uid'));
        foreach ($hasil as &$h) {
            if ($h['induk_uid'] !== null && ! isset($ada[$h['induk_uid']])) {
                $this->peringatan[] = "Induk {$h['simpeg_induk_id']} untuk {$h['nama']} tidak ada di daftar SIMPEG; induknya dikosongkan.";
                $h['induk_uid'] = null;
            }
            unset($h['simpeg_induk_id']);
        }

        return $hasil;
    }

    /** @return array<string, mixed> */
    public function petakanSimpeg(array $u): array
    {
        $jenisSimpeg = mb_strtolower(trim((string) ($u['jenis_unit'] ?? '')));
        $indukId = $u['induk_id'] ?? (is_array($u['induk'] ?? null) ? ($u['induk']['id'] ?? null) : null);

        return [
            'uid' => self::uidSimpeg($u['id'] ?? ''),
            'kode' => $u['kode'] ?? null,
            'nama' => $u['nama'] ?? null,
            'jenis' => self::jenisDariSimpeg($jenisSimpeg),
            'jenis_nama' => $u['jenis_unit_label'] ?? null,
            'induk_uid' => blank($indukId) ? null : self::uidSimpeg($indukId),
            'simpeg_induk_id' => $indukId,
            'urutan' => $u['urutan'] ?? null,
            'aktif' => array_key_exists('aktif', $u) ? (bool) $u['aktif'] : null,
            'status' => array_key_exists('aktif', $u) ? ($u['aktif'] ? 'active' : 'inactive') : null,
            'simpeg_id' => (string) ($u['id'] ?? ''),
            'simpeg_kode' => $u['kode'] ?? null,
            'simpeg_disinkron_pada' => $u['updated_at'] ?? null,
        ];
    }

    /** Kode jenis unit SIMPEG → kode jenis di SULO (sama dengan kode SIGET, huruf kecil). */
    public static function jenisDariSimpeg(string $jenis): string
    {
        $peta = array_change_key_case((array) config('services.simpeg.jenis', []));

        return $peta[$jenis] ?? $jenis;
    }

    /** Untuk perintah uji: jawaban mentah satu endpoint SIMPEG tanpa pengecekan status. */
    public function mintaSimpeg(string $path, array $query = []): Response
    {
        return $this->klienSimpeg()->get(ltrim($path, '/'), $query);
    }

    private function getSimpeg(string $path, array $query): Response
    {
        $respons = $this->mintaSimpeg($path, $query);
        if ($respons->status() === 429) {
            sleep(min(60, max(1, (int) $respons->header('Retry-After') ?: 30)));
            $respons = $this->mintaSimpeg($path, $query);
        }
        if ($respons->failed()) {
            throw new SinkronOrganisasiGagal([match ($respons->status()) {
                401 => 'SIMPEG menolak token (401). Periksa SIMPEG_API_TOKEN, atau minta token baru ke Data Center.',
                403 => 'Token tidak berhak membaca '.$path.' (403).',
                429 => 'Batas permintaan SIMPEG terlampaui (429). Coba lagi beberapa menit lagi.',
                default => "SIMPEG menjawab dengan status {$respons->status()} untuk {$path}.",
            }]);
        }

        return $respons;
    }

    private function klienSimpeg(): PendingRequest
    {
        if (! self::simpegSiap()) {
            throw new SinkronOrganisasiGagal(['SIMPEG belum diatur (SIMPEG_API_URL dan SIMPEG_API_TOKEN di .env).']);
        }

        return Http::baseUrl(rtrim((string) config('services.simpeg.url'), '/').'/')
            ->acceptJson()
            ->withToken((string) config('services.simpeg.token'))
            ->withUserAgent('SULO/'.config('app.name').' sinkron-organisasi')
            ->timeout((int) config('services.simpeg.timeout', 30));
    }

    /** @return list<array<string, mixed>> */
    public function dariBerkas(string $path): array
    {
        if (! is_readable($path)) {
            throw new SinkronOrganisasiGagal(["Berkas tidak bisa dibaca: {$path}"]);
        }

        $isi = file_get_contents($path);
        $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi); // BOM dari Excel

        return str_starts_with(ltrim($isi), '[') || str_starts_with(ltrim($isi), '{')
            ? $this->dariJson($isi)
            : $this->dariCsv($isi);
    }

    /** @return list<array<string, mixed>> */
    public function dariApi(): array
    {
        return $this->ambilApi('/organisasi');
    }

    /** @return list<array<string, mixed>> */
    public function alamatDariApi(): array
    {
        return $this->ambilApi('/organisasi/alamat');
    }

    /** @return list<array<string, mixed>> */
    private function ambilApi(string $path): array
    {
        $url = config('services.siget.url');
        if (blank($url)) {
            throw new SinkronOrganisasiGagal(['Alamat API SIGET belum diatur (SIGET_API_URL di .env).']);
        }

        $respons = Http::acceptJson()
            ->withToken((string) config('services.siget.token'))
            ->timeout(30)
            ->get(rtrim($url, '/').$path);

        if ($respons->failed()) {
            throw new SinkronOrganisasiGagal(["API SIGET menjawab dengan status {$respons->status()}."]);
        }

        return $this->dariJson($respons->body());
    }

    /** @return list<array<string, mixed>> */
    private function dariJson(string $isi): array
    {
        $data = json_decode($isi, true);
        if (! is_array($data)) {
            throw new SinkronOrganisasiGagal(['Isi JSON tidak valid.']);
        }
        if (isset($data['data']) && is_array($data['data'])) {
            $data = $data['data'];
        }

        return array_values(array_filter($data, 'is_array'));
    }

    /** @return list<array<string, mixed>> */
    private function dariCsv(string $isi): array
    {
        $baris = preg_split('/\r\n|\n|\r/', trim($isi));
        $pemisah = substr_count($baris[0] ?? '', ';') > substr_count($baris[0] ?? '', ',') ? ';' : ',';
        $kepala = array_map(fn ($k) => mb_strtolower(trim($k)), str_getcsv(array_shift($baris) ?? '', $pemisah, '"', ''));

        $hasil = [];
        foreach ($baris as $b) {
            if (trim($b) === '') {
                continue;
            }
            $nilai = str_getcsv($b, $pemisah, '"', '');
            $hasil[] = array_combine($kepala, array_pad(array_slice($nilai, 0, count($kepala)), count($kepala), null));
        }

        return $hasil;
    }
}
