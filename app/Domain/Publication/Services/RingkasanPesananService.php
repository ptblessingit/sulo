<?php

namespace App\Domain\Publication\Services;

use App\Enums\PublicationEditionStatus;
use App\Enums\PublicationOrderBatchStatus;
use App\Models\Organisasi;
use App\Models\Publication;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\PublicationOrderBatch;
use Illuminate\Support\Collection;

/**
 * Angka untuk halaman Pesanan Jemaat: ringkasan per tahun (terbitan → edisi)
 * dan matriks tempat pelayanan × edisi. Hanya membaca.
 */
class RingkasanPesananService
{
    private const ROMAWI = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];

    private const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** @return list<int> tahun yang punya edisi, terbaru di depan */
    public function daftarTahun(): array
    {
        return PublicationEdition::query()->distinct()->orderByDesc('year')->pluck('year')->map(fn ($y) => (int) $y)->all();
    }

    public function tahunBawaan(): int
    {
        return $this->daftarTahun()[0] ?? (int) now()->year;
    }

    public static function romawi(int $n): string
    {
        return self::ROMAWI[$n] ?? (string) $n;
    }

    /** Label periode dari tanggal edisi, atau dari urutan bila tanggal kosong (3 edisi: Jan–Apr, Mei–Agu, Sep–Des). */
    public function periode(int $urutan, int $perTahun, ?PublicationEdition $e = null): string
    {
        if ($e?->period_start && $e?->period_end) {
            return self::BULAN[$e->period_start->month].'–'.self::BULAN[$e->period_end->month];
        }
        if ($perTahun <= 1 || 12 % $perTahun !== 0) {
            return $perTahun <= 1 ? 'Tahunan' : 'Edisi '.self::romawi($urutan);
        }
        $panjang = intdiv(12, $perTahun);
        $awal = ($urutan - 1) * $panjang + 1;
        $akhir = min(12, $awal + $panjang - 1);

        return $awal === $akhir ? self::BULAN[$awal] : self::BULAN[$awal].'–'.self::BULAN[$akhir];
    }

    /** Ringkasan satu tahun: total, lalu per terbitan dengan slot edisi (yang belum dibuat ikut tampil). */
    public function ringkasan(int $tahun): array
    {
        $edisi = PublicationEdition::with('publication')->where('year', $tahun)->orderBy('sequence')->get();
        $ids = $edisi->pluck('id');

        $angka = PublicationEditionOrder::whereIn('publication_edition_id', $ids)->where('quantity', '>', 0)
            ->selectRaw('publication_edition_id as e, count(*) as n, coalesce(sum(quantity), 0) as q')
            ->groupBy('publication_edition_id')->get()->keyBy('e');
        $batch = PublicationOrderBatch::whereIn('publication_edition_id', $ids)
            ->selectRaw('publication_edition_id as e, status, count(*) as n')->groupBy('publication_edition_id', 'status')->get()
            ->groupBy('e');

        $terbitan = Publication::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $edisi->pluck('publication_id')))
            ->orderBy('code')->get()
            ->map(function (Publication $p) use ($edisi, $angka, $batch, $tahun) {
                $milik = $edisi->where('publication_id', $p->id)->keyBy('sequence');
                $perTahun = max(1, (int) $p->editions_per_year, (int) ($milik->keys()->max() ?? 0));
                $slot = [];
                $kurangPertama = true;
                for ($u = 1; $u <= $perTahun; $u++) {
                    $e = $milik->get($u);
                    if (! $e) {
                        $slot[] = ['ada' => false, 'urutan' => $u, 'romawi' => self::romawi($u), 'periode' => $this->periode($u, $perTahun),
                            'kode' => $p->code.'-'.$tahun.($perTahun > 1 ? '-'.str_pad((string) $u, 2, '0', STR_PAD_LEFT) : ''),
                            'perlu' => $kurangPertama && $milik->isNotEmpty()];
                        $kurangPertama = false;

                        continue;
                    }
                    $b = collect($batch->get($e->id, []))->mapWithKeys(fn ($r) => [($r->status instanceof PublicationOrderBatchStatus ? $r->status->value : $r->status) => (int) $r->n]);
                    $slot[] = [
                        'ada' => true, 'id' => $e->id, 'urutan' => $u, 'romawi' => self::romawi($u), 'kode' => $e->code, 'nama' => $e->name,
                        'periode' => $this->periode($u, $perTahun, $e), 'status' => $e->status,
                        'pemesan' => (int) ($angka->get($e->id)->n ?? 0), 'eksemplar' => (int) ($angka->get($e->id)->q ?? 0),
                        'batch' => ['draft' => (int) ($b['DRAFT'] ?? 0), 'verifikasi' => (int) ($b['VERIFIED'] ?? 0), 'kunci' => (int) ($b['LOCKED'] ?? 0)],
                    ];
                }
                $ada = collect($slot)->where('ada', true);

                return [
                    'id' => $p->id, 'kode' => $p->code, 'nama' => $p->name, 'per_tahun' => $perTahun,
                    'siklus' => $perTahun > 1 ? "Berkala · {$perTahun} edisi per tahun" : 'Tahunan · 1 edisi per tahun',
                    'bawa' => (bool) $p->carry_forward_orders,
                    'pemesan' => $ada->max('pemesan') ?? 0,
                    'eksemplar' => $ada->sum('eksemplar'),
                    'dibuka' => $ada->first(fn ($s) => $s['status'] === PublicationEditionStatus::OpenForOrder),
                    'slot' => $slot,
                ];
            })
            ->filter(fn ($t) => collect($t['slot'])->contains('ada', true))->values();

        $slotSemua = $terbitan->flatMap(fn ($t) => $t['slot']);
        $orgPemesan = PublicationEditionOrder::whereIn('publication_edition_id', $ids)->where('quantity', '>', 0)->distinct()->pluck('organization_id');
        $klasis = Organisasi::with('induk.induk')->whereIn('uid', $orgPemesan)->get()
            ->map(fn (Organisasi $o) => $o->klasis()?->uid)->filter()->unique()->count();

        return [
            'tahun' => $tahun,
            'eksemplar' => (int) $slotSemua->sum(fn ($s) => $s['eksemplar'] ?? 0),
            'tempat' => $orgPemesan->count(),
            'klasis' => $klasis,
            'dibuka' => $slotSemua->filter(fn ($s) => ($s['status'] ?? null) === PublicationEditionStatus::OpenForOrder)->count(),
            'slot' => $slotSemua->count(),
            'terbitan' => $terbitan->all(),
        ];
    }

    /**
     * Matriks tempat pelayanan × edisi untuk satu tahun, dikelompokkan per klasis.
     * $tampil: 'memesan' (yang punya pesanan) atau 'belum:<kode terbitan>' (aktif, belum memesan terbitan itu).
     */
    public function matriks(int $tahun, string $tampil = 'memesan', ?string $wilayahUid = null, string $cari = ''): array
    {
        $ringkasan = $this->ringkasan($tahun);
        $kolom = collect($ringkasan['terbitan'])->flatMap(fn ($t) => collect($t['slot'])->map(fn ($s) => [...$s, 'terbitan' => $t['kode'], 'label' => $t['per_tahun'] > 1 ? $t['nama'].' '.$s['romawi'] : $t['nama'].' '.$tahun]))->values();
        $idEdisi = $kolom->where('ada', true)->pluck('id');

        $pesanan = PublicationEditionOrder::whereIn('publication_edition_id', $idEdisi)->get(['organization_id', 'publication_edition_id', 'quantity'])
            ->groupBy('organization_id');

        if (str_starts_with($tampil, 'belum:')) {
            $kode = substr($tampil, 6);
            $edisiTerbitan = $kolom->where('terbitan', $kode)->where('ada', true)->pluck('id')->all();
            $sudah = $pesanan->filter(fn ($rows) => $rows->whereIn('publication_edition_id', $edisiTerbitan)->where('quantity', '>', 0)->isNotEmpty())->keys();
            $org = Organisasi::with('induk.induk.induk')->whereIn('jenis', Organisasi::JENIS_PEMESAN)->where('aktif', true)
                ->whereNotIn('uid', $sudah)->get();
        } else {
            $org = Organisasi::with('induk.induk.induk')->whereIn('uid', $pesanan->keys())->get();
        }

        $kata = mb_strtolower(trim($cari));
        $baris = $org->map(function (Organisasi $o) use ($pesanan) {
            $k = $o->klasis();

            return ['uid' => $o->uid, 'nama' => $o->nama, 'jenis' => $o->jenis, 'induk' => in_array($o->jenis, Organisasi::JENIS_CABANG, true) ? $o->induk?->nama : null,
                'klasis' => $k, 'wilayah' => $k?->induk,
                'jumlah' => collect($pesanan->get($o->uid, []))->pluck('quantity', 'publication_edition_id')->all()];
        })->filter(fn ($b) => $b['klasis'] !== null)
            ->when($wilayahUid, fn ($c) => $c->filter(fn ($b) => $b['wilayah']?->uid === $wilayahUid))
            ->when($kata !== '', fn ($c) => $c->filter(fn ($b) => str_contains(mb_strtolower($b['nama'].' '.$b['klasis']->nama.' '.$b['induk']), $kata)));

        $grup = $baris->groupBy(fn ($b) => $b['klasis']->uid)->map(function (Collection $rows) use ($idEdisi) {
            $k = $rows->first()['klasis'];
            $sub = [];
            foreach ($idEdisi as $id) {
                $sub[$id] = $rows->sum(fn ($r) => (int) ($r['jumlah'][$id] ?? 0));
            }

            return ['klasis' => $k->nama, 'uid' => $k->uid, 'wilayah' => $rows->first()['wilayah']?->nama, 'urutan' => [(int) ($rows->first()['wilayah']?->urutan ?? 9999), (int) ($k->urutan ?? 9999), $k->nama],
                'baris' => $rows->sortBy(fn ($r) => [$r['jenis'] === Organisasi::JENIS_JEMAAT ? 0 : 1, $r['nama']])->values()->all(), 'subtotal' => $sub];
        })->sortBy('urutan')->values();

        $wilayah = Organisasi::where('jenis', Organisasi::JENIS_WILAYAH)->where('aktif', true)->orderBy('urutan')->orderBy('nama')->pluck('nama', 'uid');

        return ['ringkasan' => $ringkasan, 'kolom' => $kolom->all(), 'grup' => $grup->all(), 'jumlah_baris' => $baris->count(), 'wilayah' => $wilayah->all()];
    }
}
