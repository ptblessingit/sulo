<?php

namespace App\Domain\Publication\Services;

use App\Domain\Publication\Exceptions\PublicationOrderBatchLockedException;
use App\Enums\ImporPesananStatus as S;
use App\Models\ImporPesanan;
use App\Models\ImporPesananBaris;
use App\Models\Organisasi;
use App\Models\Publication;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;

/**
 * Memulihkan pesanan terbitan dari ekspor Excel "Daftar Pemesan" SIGET
 * (kolom: No, Wilayah, Klasis, Jemaat / tempat pelayanan, Jenis, Item, Jumlah, No. HP pemesan).
 *
 * Langkah:
 * 1. baca()      — simpan semua baris apa adanya ke tabel sementara.
 * 2. cocokkan()  — cari organisasi (UUID SIGET) berdasarkan nama klasis + nama jemaat.
 *                  Bisa diulang kapan saja, mis. setelah data organisasi disinkronkan.
 * 3. petugas meninjau baris yang ragu / tidak cocok (pilih manual atau lewati).
 * 4. simpan()    — baris yang cocok menjadi pesanan (publication_edition_orders).
 */
class ImporPesananService
{
    public const SUMBER = 'PEMULIHAN_EXCEL';

    /** Judul kolom di Excel => kunci internal. Dicocokkan tanpa membedakan huruf besar/kecil. */
    private const KOLOM = [
        'wilayah' => ['wilayah'],
        'klasis' => ['klasis'],
        'unit' => ['jemaat / tempat pelayanan', 'jemaat', 'tempat pelayanan'],
        'jenis' => ['jenis'],
        'item' => ['item', 'terbitan', 'edisi'],
        'jumlah' => ['jumlah'],
        'telepon' => ['no. hp pemesan', 'no hp pemesan', 'no. hp', 'telepon'],
    ];

    public function __construct(private readonly BulkOrderEntryService $bulk, private readonly PublicationOrderBatchService $batches) {}

    /** @throws RuntimeException bila berkas bukan ekspor Daftar Pemesan */
    public function baca(string $path, string $namaBerkas, ?User $user = null): ImporPesanan
    {
        $reader = new Reader;
        $reader->open($path);
        $kepala = null;
        $judul = [];
        $baris = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $sel = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $row->toArray());
                    if ($kepala === null) {
                        $peta = $this->petaKepala($sel);
                        if ($peta) {
                            $kepala = $peta;
                        } elseif (filled($sel[0] ?? null)) {
                            $judul[] = (string) $sel[0];
                        }

                        continue;
                    }
                    $no = $sel[0] ?? null;
                    if (! is_numeric($no)) {
                        continue; // baris kosong atau catatan kaki
                    }
                    $ambil = fn (string $k) => isset($kepala[$k]) ? ($sel[$kepala[$k]] ?? null) : null;
                    $item = trim((string) $ambil('item'));
                    $baris[] = [
                        'no_baris' => (int) $no,
                        'wilayah' => $this->teks($ambil('wilayah')),
                        'klasis' => $this->teks($ambil('klasis')),
                        'unit' => (string) $this->teks($ambil('unit')),
                        'jenis' => $this->teks($ambil('jenis')),
                        'item' => $item,
                        'kode_edisi' => $this->kodeEdisi($item),
                        'jumlah' => max(0, (int) $ambil('jumlah')),
                        'telepon' => $this->teks($ambil('telepon')),
                    ];
                }
                break; // hanya lembar pertama
            }
        } finally {
            $reader->close();
        }

        if ($kepala === null || ! isset($kepala['unit'], $kepala['item'], $kepala['jumlah'])) {
            throw new RuntimeException('Berkas ini bukan ekspor "Daftar Pemesan" SIGET: kolom Jemaat, Item, dan Jumlah tidak ditemukan.');
        }
        if ($baris === []) {
            throw new RuntimeException('Berkas tidak berisi baris pesanan.');
        }

        return DB::transaction(function () use ($namaBerkas, $judul, $baris, $user) {
            $impor = ImporPesanan::create([
                'nama_berkas' => $namaBerkas,
                'keterangan_berkas' => Str::limit(implode(' · ', array_slice($judul, 0, 4)), 250),
                'jumlah_baris' => count($baris),
                'user_id' => $user?->id,
            ]);
            foreach (array_chunk($baris, 500) as $potong) {
                $now = now();
                ImporPesananBaris::insert(array_map(fn ($b) => [...$b, 'impor_pesanan_id' => $impor->id, 'status' => S::Menunggu->value, 'created_at' => $now, 'updated_at' => $now], $potong));
            }

            return $impor;
        });
    }

    /**
     * Mencocokkan baris yang belum tersimpan / belum dipilih manual ke organisasi pemesan.
     *
     * @return array<string, int> jumlah baris per status setelah pencocokan
     */
    public function cocokkan(ImporPesanan $impor): array
    {
        $pemesan = Organisasi::with('induk.induk')->whereIn('jenis', Organisasi::JENIS_PEMESAN)->get();
        $perKlasisUnit = [];
        $perUnit = [];
        foreach ($pemesan as $o) {
            $perKlasisUnit[$this->norm($o->klasis()?->nama).'|'.$this->norm($o->nama)][] = $o;
            $perUnit[$this->norm($o->nama)][] = $o;
        }

        $baris = $impor->baris()->whereNotIn('status', [S::Tersimpan->value, S::Manual->value, S::Dilewati->value])->get();
        $ganda = $impor->baris()->selectRaw("lower(unit) as u, lower(coalesce(klasis, '')) as k, kode_edisi, count(*) as n")
            ->groupBy('u', 'k', 'kode_edisi')->having('n', '>', 1)->get()
            ->map(fn ($r) => $r->k.'|'.$r->u.'|'.$r->kode_edisi)->flip();

        DB::transaction(function () use ($baris, $pemesan, $perKlasisUnit, $perUnit, $ganda) {
            foreach ($baris as $b) {
                [$status, $orgId, $catatan] = $this->tentukan($b, $pemesan->isEmpty(), $perKlasisUnit, $perUnit, $ganda);
                $b->update(['status' => $status, 'organization_id' => $orgId, 'catatan' => $catatan]);
            }
        });

        return $this->ringkas($impor);
    }

    /** @return array{0: S, 1: ?string, 2: ?string} */
    private function tentukan(ImporPesananBaris $b, bool $belumAdaOrganisasi, array $perKlasisUnit, array $perUnit, Collection $ganda): array
    {
        if ($b->jumlah === 0) {
            return [S::Dilewati, null, 'Jumlah 0.'];
        }
        if ($belumAdaOrganisasi) {
            return [S::Menunggu, null, 'Data organisasi belum ada. Sinkronkan dari SIGET lalu cocokkan ulang.'];
        }
        if ($ganda->has(mb_strtolower((string) $b->klasis).'|'.mb_strtolower($b->unit).'|'.$b->kode_edisi)) {
            return [S::Ragu, null, 'Jemaat dan item yang sama muncul lebih dari sekali di berkas.'];
        }

        $kandidat = $perKlasisUnit[$this->norm($b->klasis).'|'.$this->norm($b->unit)] ?? [];
        if (count($kandidat) === 1) {
            return [S::Cocok, $kandidat[0]->uid, null];
        }
        if (count($kandidat) > 1) {
            return [S::Ragu, null, count($kandidat).' organisasi bernama sama di klasis ini. Pilih manual.'];
        }

        $diKlasisLain = $perUnit[$this->norm($b->unit)] ?? [];
        if (count($diKlasisLain) === 1) {
            $o = $diKlasisLain[0];

            return [S::Ragu, $o->uid, "Nama cocok, tetapi sekarang berada di {$o->klasis()?->nama}. Periksa lalu pilih manual."];
        }

        return [S::TidakCocok, null, count($diKlasisLain) > 1 ? 'Nama ini ada di beberapa klasis lain. Pilih manual.' : 'Tidak ditemukan di data organisasi.'];
    }

    public function pilihManual(ImporPesananBaris $b, string $organizationId): void
    {
        $o = Organisasi::where('uid', $organizationId)->whereIn('jenis', Organisasi::JENIS_PEMESAN)->first()
            ?? throw new RuntimeException('Pilih Jemaat, C.K., atau T.K.');
        $this->pastikanBelumTersimpan($b);
        $b->update(['status' => S::Manual, 'organization_id' => $o->uid, 'catatan' => 'Dipilih: '.$o->nama]);
    }

    public function lewati(ImporPesananBaris $b): void
    {
        $this->pastikanBelumTersimpan($b);
        $b->update(['status' => S::Dilewati, 'catatan' => 'Dilewati petugas.']);
    }

    public function kembalikan(ImporPesananBaris $b): void
    {
        $this->pastikanBelumTersimpan($b);
        $b->update(['status' => S::Menunggu, 'organization_id' => null, 'catatan' => null]);
    }

    /**
     * Membuat edisi yang disebut di berkas tetapi belum ada, di bawah terbitan yang sudah ada
     * (kode terbitan = bagian kode edisi sebelum tanda "-", mis. MJ-2027 → MJ).
     *
     * @return array{dibuat: list<string>, tanpa_terbitan: list<string>}
     */
    public function buatEdisiYangKurang(ImporPesanan $impor): array
    {
        $hasil = ['dibuat' => [], 'tanpa_terbitan' => []];
        $items = $impor->baris()->whereNotNull('kode_edisi')->select('kode_edisi', 'item')->distinct()->get()->unique('kode_edisi');

        foreach ($items as $i) {
            if (PublicationEdition::where('code', $i->kode_edisi)->exists()) {
                continue;
            }
            $kodeTerbitan = Str::before($i->kode_edisi, '-');
            $terbitan = Publication::where('code', $kodeTerbitan)->first();
            if (! $terbitan) {
                $hasil['tanpa_terbitan'][] = $kodeTerbitan;

                continue;
            }
            preg_match('/-(\d{4})(?:-(\d{1,2}))?$/', $i->kode_edisi, $m);
            $tahun = (int) ($m[1] ?? now()->year);
            $urutan = (int) ($m[2] ?? 1);
            while (PublicationEdition::where('publication_id', $terbitan->id)->where('year', $tahun)->where('sequence', $urutan)->exists()) {
                $urutan++;
            }
            PublicationEdition::create([
                'publication_id' => $terbitan->id, 'year' => $tahun, 'sequence' => $urutan, 'code' => $i->kode_edisi,
                'name' => Str::limit(trim(Str::after($i->item, '—')) ?: $i->kode_edisi, 150, ''),
                'metadata' => ['source' => self::SUMBER, 'impor_pesanan_id' => $impor->id],
            ]);
            $hasil['dibuat'][] = $i->kode_edisi;
        }
        $hasil['tanpa_terbitan'] = array_values(array_unique($hasil['tanpa_terbitan']));

        return $hasil;
    }

    /**
     * Menyimpan baris yang cocok menjadi pesanan. Aman dijalankan ulang:
     * pesanan yang sudah ada dengan jumlah sama ditautkan saja, yang berbeda tidak ditimpa.
     *
     * @return array{tersimpan: int, sudah_ada: int, bentrok: int, tanpa_edisi: int, tanpa_klasis: int, terkunci: int}
     */
    public function simpan(ImporPesanan $impor): array
    {
        $h = ['tersimpan' => 0, 'sudah_ada' => 0, 'bentrok' => 0, 'tanpa_edisi' => 0, 'tanpa_klasis' => 0, 'terkunci' => 0];
        $edisi = PublicationEdition::whereIn('code', $impor->baris()->distinct()->pluck('kode_edisi')->filter())->get()->keyBy('code');
        $siap = $impor->baris()->whereIn('status', [S::Cocok->value, S::Manual->value])->with('organisasi.induk.induk')->get();

        foreach ($siap->groupBy('kode_edisi') as $kode => $barisEdisi) {
            $e = $edisi->get($kode);
            if (! $e) {
                $h['tanpa_edisi'] += $barisEdisi->count();

                continue;
            }
            foreach ($barisEdisi as $b) {
                $klasis = $b->organisasi?->klasis();
                if (! $klasis) {
                    $h['tanpa_klasis']++;
                    $b->update(['status' => S::Ragu, 'catatan' => 'Klasis organisasi ini tidak ditemukan di data organisasi.']);

                    continue;
                }
                $ada = PublicationEditionOrder::where('publication_edition_id', $e->id)->where('organization_id', $b->organization_id)->first();
                if ($ada) {
                    if ($ada->quantity === $b->jumlah) {
                        $b->update(['status' => S::Tersimpan, 'publication_edition_order_id' => $ada->id, 'catatan' => 'Pesanan sudah ada dengan jumlah sama.']);
                        $h['sudah_ada']++;
                    } else {
                        $b->update(['status' => S::Ragu, 'catatan' => "Sudah ada pesanan {$ada->quantity} eksemplar untuk edisi ini. Tidak ditimpa."]);
                        $h['bentrok']++;
                    }

                    continue;
                }
                try {
                    DB::transaction(function () use ($e, $b, $klasis, $impor) {
                        $this->batches->getOrCreate($e, $klasis->uid);
                        $order = $this->bulk->save($e, [$b->organization_id => $b->jumlah], $klasis->uid, self::SUMBER)[$b->organization_id];
                        $order->update(['metadata' => [...($order->metadata ?? []), 'public_order' => [
                            'contact_phone' => $b->telepon,
                            'source' => self::SUMBER,
                            'impor_pesanan_id' => $impor->id,
                            'no_baris' => $b->no_baris,
                        ]]]);
                        $b->update(['status' => S::Tersimpan, 'publication_edition_order_id' => $order->id, 'catatan' => null]);
                    });
                    $h['tersimpan']++;
                } catch (PublicationOrderBatchLockedException $ex) {
                    $b->update(['status' => S::Ragu, 'catatan' => $ex->getMessage()]);
                    $h['terkunci']++;
                }
            }
        }
        if ($h['tersimpan'] > 0) {
            $impor->update(['disimpan_pada' => now()]);
        }

        return $h;
    }

    /** @return array<string, int> */
    public function ringkas(ImporPesanan $impor): array
    {
        return $impor->baris()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
    }

    /** Kode edisi dari teks item, mis. "MJ-2027 — Membangun Jemaat Edisi 2027" → "MJ-2027". */
    public function kodeEdisi(string $item): ?string
    {
        $kode = trim(preg_split('/\s+[—–-]\s+/u', $item, 2)[0] ?? '');

        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,49}$/', $kode) ? strtoupper($kode) : null;
    }

    /** Nama untuk dicocokkan: huruf kecil, tanpa tanda baca dan apostrof, spasi dirapikan. */
    public function norm(?string $teks): string
    {
        $t = mb_strtolower((string) $teks);
        $t = str_replace(["'", '’', '‘', '`', '´'], '', $t);
        $t = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t);

        return trim(preg_replace('/\s+/', ' ', $t));
    }

    private function pastikanBelumTersimpan(ImporPesananBaris $b): void
    {
        if ($b->status === S::Tersimpan) {
            throw new RuntimeException('Baris ini sudah menjadi pesanan.');
        }
    }

    /** @return array<string, int>|null */
    private function petaKepala(array $sel): ?array
    {
        $peta = [];
        foreach ($sel as $i => $v) {
            $v = mb_strtolower(trim((string) $v));
            foreach (self::KOLOM as $kunci => $nama) {
                if (! isset($peta[$kunci]) && in_array($v, $nama, true)) {
                    $peta[$kunci] = $i;
                }
            }
        }

        return isset($peta['unit'], $peta['jumlah']) ? $peta : null;
    }

    private function teks(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
