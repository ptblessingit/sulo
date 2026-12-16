<?php

namespace App\Services\Organisasi;

use Illuminate\Support\Facades\Http;

/**
 * Membaca daftar organisasi dari berkas ekspor SIGET (CSV atau JSON) atau dari API SIGET
 * (`{SIGET_API_URL}/organisasi` dan `/organisasi/alamat`, mis. SIGET_API_URL=https://siget.example/api/sulo).
 *
 * Kolom yang dipakai: siget_id (atau id), kode, nama, jenis, induk_siget_id (atau parent_id), aktif.
 * JSON boleh berupa daftar langsung atau objek dengan kunci `data`.
 */
class SumberOrganisasi
{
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
