<?php

namespace App\Services\Pemulihan;

use App\Domain\Publication\Services\CongregationPriceClassAssignmentService;
use App\Domain\Publication\Services\UbahPesananService;
use App\Enums\PublicationPriceClass;
use App\Models\AlamatOrganisasi;
use App\Models\InvoiceTerbitan;
use App\Models\Organisasi;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\PublicationOrderChange;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Memulihkan kelas harga dan alamat dari database SIGET lama (VPS Biznet, data sampai 14 Des 2026)
 * yang diekspor ke berkas JSON `sulo-pemulihan-siget-lama/1`.
 *
 * Organisasi dicocokkan lewat id SIMPEG (SIGET lama menyimpannya sebagai rujukan `siget_core`),
 * cadangannya kode SIMPEG. Data yang sudah diisi di SULO tidak pernah ditimpa: bila berbeda,
 * hanya dilaporkan.
 *
 * Format 2 juga menyelaraskan pesanan (tambah yang hilang; jumlah berbeda diambil dari SIGET lama kecuali
 * pesanan itu sudah diubah di SULO), mengisi kontak formulir lama, dan mengimpor invoice lama INV-2027-…
 * apa adanya (nomor, tanggal, kelas, dan harga yang tercetak), supaya jemaat tidak ditagih dua kali.
 */
class PemulihanSigetLama
{
    public const FORMAT = 'sulo-pemulihan-siget-lama/1';

    /** Format 2 menambah kontak formulir lama dan invoice lama; pesanan ikut diselaraskan. */
    public const FORMAT_2 = 'sulo-pemulihan-siget-lama/2';

    public const SUMBER_PESANAN = 'PEMULIHAN_SIGET';

    /** Perubahan dengan sumber ini tidak dianggap "diubah di SULO". */
    private const SUMBER_IMPOR = ['PEMULIHAN_EXCEL', self::SUMBER_PESANAN];

    public const SUMBER_ALAMAT = 'SIGET_LAMA';

    public const ALASAN = 'Dipulihkan dari SIGET lama (data s.d. 14 Des 2026)';

    /** @var list<array<string, mixed>> Baris laporan: bagian, status, organisasi, nilai lama dan SULO, catatan. */
    public array $laporan = [];

    /** @var array<string, array<string, int>> */
    public array $ringkasan = [];

    private Collection $perId;

    private Collection $perKode;

    /** @var array<int, true> organisasi yang (akan) punya alamat setelah langkah alamat */
    private array $punyaAlamat = [];

    /** @var array<string, true> edisi|uid pesanan yang (akan) ada di SULO */
    private array $adaPesanan = [];

    /** @return array<string, mixed> */
    public static function baca(string $berkas): array
    {
        if (! is_file($berkas) || ! is_readable($berkas)) {
            throw new InvalidArgumentException("Berkas tidak ditemukan: {$berkas}");
        }
        $data = json_decode((string) file_get_contents($berkas), true, flags: JSON_THROW_ON_ERROR);
        if (! in_array($data['format'] ?? null, [self::FORMAT, self::FORMAT_2], true) || ! is_array($data['kelas'] ?? null) || ! is_array($data['alamat'] ?? null)) {
            throw new InvalidArgumentException('Bukan berkas pemulihan SIGET lama ('.self::FORMAT.').');
        }

        return $data;
    }

    /**
     * Menjalankan pencocokan. Dengan $simpan, kelas dan alamat yang belum ada di SULO disimpan;
     * tanpa $simpan tidak ada yang diubah (uji).
     *
     * @param  array<string, mixed>  $data
     */
    public function jalankan(array $data, bool $simpan = false, bool $cocokkanNama = true): void
    {
        $this->laporan = [];
        $this->ringkasan = [];
        $org = Organisasi::with(['kelasHarga', 'alamat', 'induk.induk'])->get();
        $this->perId = $org->filter(fn ($o) => filled($o->simpeg_id))->keyBy(fn ($o) => (string) $o->simpeg_id);
        $this->perKode = $org->filter(fn ($o) => filled($o->simpeg_kode))->keyBy(fn ($o) => mb_strtoupper((string) $o->simpeg_kode));
        $this->punyaAlamat = $org->filter(fn ($o) => filled($o->alamat?->alamat))->mapWithKeys(fn ($o) => [$o->id => true])->all();
        $this->adaPesanan = [];

        $v2 = ($data['format'] ?? null) === self::FORMAT_2;
        $kerja = function () use ($data, $simpan, $cocokkanNama, $org, $v2) {
            $this->kelas($data['kelas'], $simpan);
            $this->alamat($data['alamat'], $simpan, $cocokkanNama ? $org : null);
            $this->pesanan($data['pesanan'] ?? [], $simpan && $v2, $v2);
            if ($v2) {
                $this->kontak($data['pesanan'] ?? [], $simpan);
                $this->invoice($data['invoice'] ?? [], $simpan);
            }
        };
        $simpan ? DB::transaction($kerja) : $kerja();
    }

    private function cari(array $r): array
    {
        $o = filled($r['simpeg_id'] ?? null) ? $this->perId->get((string) $r['simpeg_id']) : null;
        if ($o) {
            $kodeBeda = filled($r['kode'] ?? null) && filled($o->simpeg_kode) && mb_strtoupper($r['kode']) !== mb_strtoupper($o->simpeg_kode);

            return [$o, $kodeBeda ? 'id cocok, kode berbeda ('.$r['kode'].' / '.$o->simpeg_kode.')' : null];
        }
        $o = filled($r['kode'] ?? null) ? $this->perKode->get(mb_strtoupper($r['kode'])) : null;

        return [$o, $o ? 'dicocokkan lewat kode SIMPEG' : null];
    }

    private function kelas(array $baris, bool $simpan): void
    {
        $layanan = app(CongregationPriceClassAssignmentService::class);
        foreach ($baris as $r) {
            $kelas = PublicationPriceClass::tryFrom((string) ($r['kelas'] ?? ''));
            [$o, $catatan] = $this->cari($r);
            $status = match (true) {
                $kelas === null => 'kelas_tidak_dikenal',
                $o === null => 'organisasi_tidak_ditemukan',
                ! in_array($o->jenis, Organisasi::JENIS_PEMESAN, true) => 'bukan_pemesan',
                $o->kelasHarga === null => 'baru',
                $o->kelasHarga->price_class === $kelas => 'sama',
                default => 'beda_tidak_ditimpa',
            };
            if ($status === 'baru' && $simpan) {
                $layanan->assign($o->uid, $kelas, ['source' => 'siget-lama', 'siget_diperbarui' => $r['diperbarui'] ?? null], alasan: self::ALASAN);
            }
            $this->catat('kelas', $status, $r, $o, $kelas?->value, $o?->kelasHarga?->price_class?->value, $catatan);
        }
    }

    private function alamat(array $baris, bool $simpan, ?Collection $semua): void
    {
        $sudahDipakai = [];
        foreach ($baris as $r) {
            [$o, $catatan] = $this->cari($r);
            if (! $o && $semua) {
                [$o, $catatan] = $this->cocokNama($r, $semua);
            }
            $teks = trim((string) ($r['alamat'] ?? ''));
            $status = match (true) {
                $o === null => 'organisasi_tidak_ditemukan',
                isset($sudahDipakai[$o->id]) => 'ganda_di_berkas',
                $teks === '' => 'alamat_kosong',
                $o->alamat === null || blank($o->alamat->alamat) => 'baru',
                $this->normal($o->alamat->alamat) === $this->normal($teks) => 'sama',
                default => 'beda_tidak_ditimpa',
            };
            if ($o) {
                $sudahDipakai[$o->id] = true;
                if (in_array($status, ['baru', 'sama', 'beda_tidak_ditimpa'], true)) {
                    $this->punyaAlamat[$o->id] = true;
                }
            }
            if ($status === 'baru' && $simpan) {
                AlamatOrganisasi::updateOrCreate(['organisasi_id' => $o->id], [
                    'nama_penerima' => mb_substr(trim((string) ($r['penerima'] ?? '')), 0, 255) ?: null,
                    'alamat' => $teks, 'sumber' => self::SUMBER_ALAMAT, 'disinkron_pada' => now(),
                ]);
            }
            $lembar = trim(($r['lembar'] ?? '').' baris '.($r['baris'] ?? ''));
            $this->catat('alamat', $status, $r + ['nama' => $r['nama_siget'] ?? $r['penerima'] ?? null], $o, $teks, $o?->alamat?->alamat,
                trim(($catatan ? $catatan.'; ' : '').'Excel '.$lembar.($r['klasis'] ?? null ? ', klasis '.$r['klasis'] : '')));
        }
    }

    /** Baris alamat yang dulu belum tercocok di SIGET: dicari dengan nama yang sama di klasis yang sama. */
    private function cocokNama(array $r, Collection $semua): array
    {
        $nama = $this->namaInti((string) ($r['penerima'] ?? ''));
        $klasis = $this->namaInti((string) ($r['klasis'] ?? ''));
        if ($nama === '') {
            return [null, null];
        }
        $calon = $semua->filter(fn (Organisasi $o) => in_array($o->jenis, Organisasi::JENIS_PEMESAN, true)
            && $this->namaInti($o->nama) === $nama
            && ($klasis === '' || $this->namaInti((string) $o->klasis()?->nama) === $klasis));

        return $calon->count() === 1 ? [$calon->first(), 'dicocokkan lewat nama dan klasis'] : [null, $calon->count() > 1 ? $calon->count().' calon dengan nama sama' : null];
    }

    /**
     * Pesanan SIGET lama vs SULO. Dengan $selaraskan: yang tidak ada di SULO ditambahkan; jumlah berbeda
     * diambil dari SIGET lama kecuali pesanan SULO sudah diubah setelah diimpor (SULO dipertahankan).
     */
    private function pesanan(array $baris, bool $simpan, bool $selaraskan): void
    {
        $edisi = PublicationEdition::all()->keyBy('code');
        $sulo = PublicationEditionOrder::whereIn('publication_edition_id', $edisi->pluck('id'))->get()
            ->keyBy(fn ($p) => $p->publication_edition_id.'|'.$p->organization_id);
        $diubahSulo = PublicationOrderChange::whereIn('publication_edition_order_id', $sulo->pluck('id'))
            ->whereNotIn('source', self::SUMBER_IMPOR)->distinct()->pluck('publication_edition_order_id')->flip();
        $ubah = app(UbahPesananService::class);
        foreach ($baris as $r) {
            [$o, $catatan] = $this->cari($r);
            $e = $edisi->get($r['edisi'] ?? '');
            $p = $o && $e ? $sulo->get($e->id.'|'.$o->uid) : null;
            $jumlah = (int) ($r['jumlah'] ?? 0);
            $status = match (true) {
                $e === null => 'edisi_tidak_ada_di_sulo',
                $o === null => 'organisasi_tidak_ditemukan',
                $p === null && $jumlah === 0 => 'sama',
                $p === null => $selaraskan ? 'tambah' : 'tidak_ada_di_sulo',
                (int) $p->quantity === $jumlah => 'sama',
                ! $selaraskan => 'jumlah_beda',
                $diubahSulo->has($p->id) => 'beda_sulo_dipertahankan',
                default => 'perbarui',
            };
            if ($simpan && in_array($status, ['tambah', 'perbarui'], true)) {
                try {
                    $ubah->ubah($e, $o->uid, $jumlah, self::ALASAN, null, self::SUMBER_PESANAN);
                } catch (ValidationException $ex) {
                    $status = 'gagal';
                    $catatan = trim(($catatan ? $catatan.'; ' : '').collect($ex->errors())->flatten()->first());
                }
            }
            if ($o && $e && ($p !== null || in_array($status, ['tambah'], true))) {
                $this->adaPesanan[$e->id.'|'.$o->uid] = true;
            }
            $this->catat('pesanan', $status, $r, $o, (string) $jumlah, $p ? (string) $p->quantity : null,
                trim(($r['edisi'] ?? '').' · diubah '.($r['diubah'] ?? '-').' · '.($r['sumber'] ?? '-').($catatan ? ' · '.$catatan : '')));
        }
    }

    /**
     * Kontak dari formulir pesanan lama (nama pemesan, no. HP, alamat kirim) ke metadata pesanan SULO
     * bila belum ada; alamat kirim dipakai sebagai alamat jemaat yang masih kosong.
     */
    private function kontak(array $baris, bool $simpan): void
    {
        $edisi = PublicationEdition::pluck('id', 'code');
        $terbaru = [];
        foreach ($baris as $r) {
            $k = array_filter((array) ($r['kontak'] ?? []), fn ($v) => filled($v));
            if ($k === []) {
                continue;
            }
            [$o] = $this->cari($r);
            $eid = $edisi[$r['edisi'] ?? ''] ?? null;
            if (! $o || ! $eid) {
                $this->catat('kontak', 'organisasi_tidak_ditemukan', $r, $o, $k['contact_name'] ?? null, null, $r['edisi'] ?? null);

                continue;
            }
            $p = PublicationEditionOrder::where('publication_edition_id', $eid)->where('organization_id', $o->uid)->first();
            $ada = (array) ($p?->metadata['public_order'] ?? []);
            $status = match (true) {
                $p === null && ! isset($this->adaPesanan[$eid.'|'.$o->uid]) => 'pesanan_tidak_ada',
                filled($ada['contact_name'] ?? null) => 'sudah_ada',
                default => 'diisi',
            };
            if ($status === 'diisi' && $simpan && $p) {
                $p->update(['metadata' => [...($p->metadata ?? []), 'public_order' => [...$k, ...array_filter($ada, fn ($v) => filled($v)), 'dipulihkan_dari' => 'siget-lama']]]);
            }
            $this->catat('kontak', $status, $r, $o, trim(($k['contact_name'] ?? '').' '.($k['contact_phone'] ?? '')), $ada['contact_name'] ?? null, $r['edisi'] ?? null);
            if (filled($k['delivery_address'] ?? null) && (($terbaru[$o->id]['submitted_at'] ?? '') <= ($k['submitted_at'] ?? ''))) {
                $terbaru[$o->id] = $k + ['org' => $o, 'r' => $r];
            }
        }
        foreach ($terbaru as $id => $k) {
            $status = isset($this->punyaAlamat[$id]) ? 'alamat_sudah_ada' : 'alamat_dari_formulir';
            if ($status === 'alamat_dari_formulir' && $simpan) {
                AlamatOrganisasi::updateOrCreate(['organisasi_id' => $id], [
                    'nama_penerima' => mb_substr((string) ($k['contact_name'] ?? ''), 0, 255) ?: null,
                    'telepon' => mb_substr((string) ($k['contact_phone'] ?? ''), 0, 255) ?: null,
                    'alamat' => trim((string) $k['delivery_address']), 'sumber' => self::SUMBER_ALAMAT.'_FORM', 'disinkron_pada' => now(),
                ]);
                $this->punyaAlamat[$id] = true;
            }
            $this->catat('alamat', $status, $k['r'], $k['org'], $k['delivery_address'], null, 'alamat kirim dari formulir pesanan lama');
        }
    }

    /** Invoice lama INV-2027-… diimpor apa adanya, terhubung ke pesanan SULO. */
    private function invoice(array $baris, bool $simpan): void
    {
        $edisi = PublicationEdition::all()->keyBy('code');
        $ada = InvoiceTerbitan::whereIn('nomor', collect($baris)->pluck('nomor'))->pluck('nomor')->flip();
        foreach ($baris as $r) {
            [$o, $catatan] = $this->cari($r);
            $e = $edisi->get($r['edisi'] ?? '');
            $kelas = PublicationPriceClass::tryFrom((string) ($r['kelas'] ?? ''));
            $p = $o && $e ? PublicationEditionOrder::where('publication_edition_id', $e->id)->where('organization_id', $o->uid)->first() : null;
            $klasis = $o?->klasis();
            $status = match (true) {
                $ada->has($r['nomor'] ?? '') => 'sudah_ada',
                $e === null => 'edisi_tidak_ada_di_sulo',
                $o === null => 'organisasi_tidak_ditemukan',
                $klasis === null => 'klasis_tidak_diketahui',
                $kelas === null => 'kelas_tidak_dikenal',
                $p === null && ! isset($this->adaPesanan[$e->id.'|'.$o->uid]) => 'pesanan_tidak_ada',
                default => 'impor',
            };
            $batal = ($r['status'] ?? '') === 'CANCELLED';
            if ($status === 'impor' && $simpan && $p) {
                $inv = InvoiceTerbitan::create([
                    'nomor' => $r['nomor'], 'tahun' => (int) $e->year, 'organization_id' => $o->uid, 'klasis_organization_id' => $klasis->uid,
                    'penerima_nama' => $r['nama'] ?: $o->nama, 'penerima_jenis' => $o->jenis_nama, 'klasis_nama' => $klasis->nama,
                    'wilayah_nama' => $klasis->induk?->nama, 'kelas_harga' => $kelas->value,
                    'kontak_telepon' => mb_substr((string) ($p->metadata['public_order']['contact_phone'] ?? ''), 0, 30) ?: null,
                    'tanggal' => $r['tanggal'], 'jatuh_tempo' => null, 'total' => (int) $r['total'], 'dibayar' => 0,
                    'status' => $batal ? InvoiceTerbitan::BATAL : InvoiceTerbitan::TERBIT, 'jenis' => InvoiceTerbitan::TAGIHAN,
                    'dibatalkan_pada' => $batal ? ($r['dibatalkan'] ? Carbon::parse($r['dibatalkan']) : now()) : null,
                    'alasan_batal' => $batal ? mb_substr('Dibatalkan di SIGET lama'.($r['alasan_batal'] ? ': '.$r['alasan_batal'] : ''), 0, 255) : null,
                    'metadata' => ['sumber' => 'siget-lama', 'diterbitkan' => $r['diterbitkan'] ?? null, 'catatan' => $r['catatan'] ?? null],
                ]);
                $inv->forceFill(['created_at' => $r['diterbitkan'] ?? now()])->save();
                $inv->baris()->create(['publication_edition_order_id' => $p->id, 'publication_edition_id' => $e->id, 'kode_edisi' => $e->code,
                    'nama_terbitan' => $e->name, 'jumlah' => (int) $r['jumlah'], 'harga' => (int) $r['harga'], 'subtotal' => (int) $r['subtotal']]);
                // Pesanan yang sudah ditagih memakai harga di invoicenya.
                if (! $batal && $p->unit_price_snapshot === null) {
                    $p->forceFill(['price_class_snapshot' => $kelas->value, 'unit_price_snapshot' => (int) $r['harga'], 'subtotal' => (int) $r['harga'] * $p->quantity])->save();
                }
            }
            $this->catat('invoice', $status, $r, $o, ($r['nomor'] ?? '').' · '.($r['jumlah'] ?? 0).' eks · Rp '.number_format((int) ($r['total'] ?? 0), 0, ',', '.').($batal ? ' · BATAL' : ''),
                $p ? (string) $p->quantity.' eks dipesan' : null, $catatan);
        }
    }

    private function catat(string $bagian, string $status, array $r, ?Organisasi $o, ?string $lama, ?string $sulo, ?string $catatan): void
    {
        $this->ringkasan[$bagian][$status] = ($this->ringkasan[$bagian][$status] ?? 0) + 1;
        $this->laporan[] = ['bagian' => $bagian, 'status' => $status, 'simpeg_id' => $r['simpeg_id'] ?? null, 'kode' => $r['kode'] ?? null,
            'nama_siget' => $r['nama'] ?? null, 'nama_sulo' => $o?->nama, 'klasis_sulo' => $o?->klasis()?->nama,
            'nilai_siget_lama' => $lama, 'nilai_sulo' => $sulo, 'catatan' => $catatan];
    }

    /** Menulis laporan CSV (pemisah titik koma, siap dibuka Excel). */
    public function tulisLaporan(string $path): string
    {
        @mkdir(dirname($path), 0700, true);
        $f = fopen($path, 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, array_keys($this->laporan[0] ?? ['bagian' => 1]), ';');
        foreach ($this->laporan as $b) {
            fputcsv($f, $b, ';');
        }
        fclose($f);
        @chmod($path, 0600);

        return $path;
    }

    private function normal(string $s): string
    {
        return Str::of($s)->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->squish()->toString();
    }

    private function namaInti(string $s): string
    {
        return Str::of($s)->lower()->replaceMatches('/\b(gereja toraja|jemaat|klasis|c\s*\.?\s*k|t\s*\.?\s*k|cabang kebaktian|tempat kebaktian)\b\.?/', ' ')
            ->replaceMatches('/[^a-z0-9]+/', ' ')->squish()->toString();
    }
}
