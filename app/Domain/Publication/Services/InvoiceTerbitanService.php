<?php

namespace App\Domain\Publication\Services;

use App\Enums\PublicationOrderBatchStatus as St;
use App\Models\InvoiceTerbitan;
use App\Models\InvoiceTerbitanBaris;
use App\Models\Organisasi;
use App\Models\Pengaturan;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\PublicationOrderBatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menerbitkan invoice PT SULO dari batch klasis yang sudah dikunci.
 * Per edisi: satu invoice per tempat pelayanan per edisi. Gabungan: satu invoice per tempat pelayanan berisi
 * beberapa edisi. Yang sudah ditagih tidak ditagih dua kali.
 *
 * Bila pesanan diubah setelah ditagih: tambahan ditagih dengan invoice susulan (hanya selisihnya),
 * pengurangan dibuat nota kredit yang mengurangi invoice asalnya. Invoice lama tidak pernah diubah.
 */
class InvoiceTerbitanService
{
    public function __construct(private readonly BatchKlasisService $batch) {}

    /**
     * Eksemplar yang sudah ditagih bersih per pesanan: baris invoice aktif dikurangi baris nota kredit aktif.
     *
     * @param  iterable<string>  $orderIds
     * @return array<string, int>
     */
    public function tertagih(iterable $orderIds): array
    {
        $ids = collect($orderIds)->values()->all();
        if ($ids === []) {
            return [];
        }

        return InvoiceTerbitanBaris::query()
            ->join('invoice_terbitan as i', 'i.id', '=', 'invoice_terbitan_baris.invoice_terbitan_id')
            ->whereIn('publication_edition_order_id', $ids)->where('i.status', InvoiceTerbitan::TERBIT)
            ->selectRaw("publication_edition_order_id as oid, sum(case when i.jenis = 'KREDIT' then -jumlah else jumlah end) as n")
            ->groupBy('publication_edition_order_id')->pluck('n', 'oid')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Pesanan dari batch terkunci yang jumlahnya melebihi yang sudah ditagih, dikelompokkan per tempat pelayanan.
     * Pesanan yang pernah ditagih hanya membawa selisihnya (susulan).
     */
    public function belumDitagih(string $klasisUid, array $edisiIds): Collection
    {
        $hasil = collect();
        foreach ($edisiIds as $id) {
            $b = PublicationOrderBatch::where('publication_edition_id', $id)->where('klasis_organization_id', $klasisUid)->first();
            if (! $b || $b->status !== St::Locked) {
                continue;
            }
            $hasil = $hasil->merge($this->batch->pesanan($b));
        }
        $sudah = $this->tertagih($hasil->pluck('id'));

        return $hasil->map(function ($o) use ($sudah) {
            $t = $sudah[$o->id] ?? 0;
            if ($o->quantity <= $t) {
                return null;
            }
            $o = clone $o;
            $o->setAttribute('susulan_dari', $t);
            $o->quantity = $o->quantity - $t;
            $o->subtotal = (int) $o->unit_price_snapshot * $o->quantity;

            return $o;
        })->filter()->groupBy('organization_id');
    }

    /**
     * Pesanan yang jumlahnya sekarang lebih kecil dari yang sudah ditagih (perlu nota kredit), per tempat pelayanan.
     *
     * @param  list<string>|null  $orgUids
     * @return Collection<string, Collection<int, array{order: PublicationEditionOrder, kurang: int}>>
     */
    public function perluKredit(int $tahun, ?array $orgUids = null): Collection
    {
        $pesanan = PublicationEditionOrder::whereIn('publication_edition_id', PublicationEdition::where('year', $tahun)->select('id'))
            ->when($orgUids !== null, fn ($q) => $q->whereIn('organization_id', $orgUids))
            ->whereIn('id', InvoiceTerbitanBaris::select('publication_edition_order_id'))->get();
        $sudah = $this->tertagih($pesanan->pluck('id'));

        return $pesanan->filter(fn ($o) => ($sudah[$o->id] ?? 0) > $o->quantity)
            ->map(fn ($o) => ['order' => $o, 'kurang' => $sudah[$o->id] - $o->quantity])
            ->groupBy(fn ($r) => $r['order']->organization_id);
    }

    /**
     * Nota kredit untuk satu tempat pelayanan: setiap pengurangan dibebankan ke invoice terbaru yang memuat
     * pesanan itu. Satu nota kredit per invoice asal.
     *
     * @return list<InvoiceTerbitan>
     */
    public function terbitkanKredit(int $tahun, string $orgUid, string $alasan, ?string $oleh): array
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw ValidationException::withMessages(['alasan' => 'Alasan nota kredit wajib diisi.']);
        }

        return DB::transaction(function () use ($tahun, $orgUid, $alasan, $oleh) {
            InvoiceTerbitan::where('organization_id', $orgUid)->lockForUpdate()->get();
            $perlu = $this->perluKredit($tahun, [$orgUid])->get($orgUid, collect());
            if ($perlu->isEmpty()) {
                throw ValidationException::withMessages(['invoice' => 'Tidak ada pengurangan pesanan yang perlu nota kredit.']);
            }
            $perAsal = [];
            foreach ($perlu as ['order' => $o, 'kurang' => $kurang]) {
                $baris = InvoiceTerbitanBaris::with('invoice')->where('publication_edition_order_id', $o->id)
                    ->whereHas('invoice', fn ($q) => $q->where('status', InvoiceTerbitan::TERBIT)->where('jenis', InvoiceTerbitan::TAGIHAN))
                    ->get()->sortByDesc(fn ($b) => $b->invoice->nomor);
                foreach ($baris as $b) {
                    if ($kurang <= 0) {
                        break;
                    }
                    $sudahDikredit = (int) InvoiceTerbitanBaris::where('publication_edition_order_id', $o->id)
                        ->whereHas('invoice', fn ($q) => $q->where('status', InvoiceTerbitan::TERBIT)->where('invoice_asal_id', $b->invoice_terbitan_id))->sum('jumlah');
                    $ambil = min($kurang, $b->jumlah - $sudahDikredit);
                    if ($ambil > 0) {
                        $perAsal[$b->invoice_terbitan_id][] = [$b, $ambil];
                        $kurang -= $ambil;
                    }
                }
            }
            $dibuat = [];
            foreach ($perAsal as $asalId => $isi) {
                $asal = InvoiceTerbitan::lockForUpdate()->findOrFail($asalId);
                $total = (int) collect($isi)->sum(fn ($x) => $x[0]->harga * $x[1]);
                $nk = $asal->replicate(['nomor', 'total', 'dibayar', 'dikreditkan', 'status', 'jenis', 'invoice_asal_id', 'dibuat_oleh', 'dibatalkan_pada', 'dibatalkan_oleh', 'alasan_batal', 'metadata', 'jatuh_tempo']);
                $nk->fill(['nomor' => $this->nomorKredit($tahun), 'jenis' => InvoiceTerbitan::KREDIT, 'invoice_asal_id' => $asal->id,
                    'tanggal' => today(), 'jatuh_tempo' => null, 'total' => $total, 'dibayar' => 0, 'dikreditkan' => 0, 'status' => InvoiceTerbitan::TERBIT,
                    'dibuat_oleh' => $oleh, 'metadata' => ['alasan' => mb_substr($alasan, 0, 255)]])->save();
                foreach ($isi as [$b, $jumlah]) {
                    $nk->baris()->create(['publication_edition_order_id' => $b->publication_edition_order_id, 'publication_edition_id' => $b->publication_edition_id,
                        'kode_edisi' => $b->kode_edisi, 'nama_terbitan' => $b->nama_terbitan, 'jumlah' => $jumlah, 'harga' => $b->harga, 'subtotal' => $b->harga * $jumlah]);
                }
                $asal->update(['dikreditkan' => $asal->dikreditkan + $total]);
                $dibuat[] = $nk->load('baris');
            }

            return $dibuat;
        });
    }

    /** SL-NK-<tahun>-<6 digit>, berurutan per tahun. */
    public function nomorKredit(int $tahun): string
    {
        DB::table('nomor_nota_kredit_terbitan')->insertOrIgnore(['tahun' => $tahun, 'terakhir' => 0]);
        $baris = DB::table('nomor_nota_kredit_terbitan')->where('tahun', $tahun)->lockForUpdate()->first();
        $n = $baris->terakhir + 1;
        DB::table('nomor_nota_kredit_terbitan')->where('tahun', $tahun)->update(['terakhir' => $n]);

        return sprintf('SL-NK-%d-%06d', $tahun, $n);
    }

    /**
     * @param  list<string>  $edisiIds
     * @param  string|null  $hanyaOrg  terbitkan hanya untuk satu tempat pelayanan; edisi yang batchnya belum dikunci dilewati
     * @return list<InvoiceTerbitan>
     */
    public function terbitkan(string $klasisUid, array $edisiIds, bool $gabung, ?string $oleh, ?string $hanyaOrg = null): array
    {
        $edisi = PublicationEdition::with('publication')->whereIn('id', $edisiIds)->orderBy('code')->get()->keyBy('id');
        if ($edisi->isEmpty()) {
            throw ValidationException::withMessages(['invoice' => 'Pilih minimal satu edisi.']);
        }
        $tidakKunci = $edisi->filter(fn ($e) => PublicationOrderBatch::where('publication_edition_id', $e->id)
            ->where('klasis_organization_id', $klasisUid)->where('status', St::Locked->value)->doesntExist()
            && PublicationOrderBatch::where('publication_edition_id', $e->id)->where('klasis_organization_id', $klasisUid)->exists());
        if ($tidakKunci->isNotEmpty() && $hanyaOrg === null) {
            throw ValidationException::withMessages(['invoice' => 'Batch klasis untuk '.$tidakKunci->pluck('code')->implode(', ').' belum dikunci.']);
        }

        return DB::transaction(function () use ($klasisUid, $edisi, $gabung, $oleh, $hanyaOrg) {
            // Antrekan pembuatan invoice untuk klasis yang sama.
            PublicationOrderBatch::where('klasis_organization_id', $klasisUid)->whereIn('publication_edition_id', $edisi->keys())->lockForUpdate()->get();
            $kelompok = $this->belumDitagih($klasisUid, $edisi->keys()->all());
            if ($hanyaOrg !== null) {
                $kelompok = $kelompok->only([$hanyaOrg]);
            }
            if ($kelompok->isEmpty()) {
                throw ValidationException::withMessages(['invoice' => 'Tidak ada pesanan yang belum ditagih di batch terkunci.']);
            }
            $org = Organisasi::with('induk.induk.induk')->whereIn('uid', $kelompok->keys())->get()->keyBy('uid');
            $set = Pengaturan::aktif();
            $dibuat = [];
            foreach ($kelompok->sortBy(fn ($r, $uid) => $org[$uid]?->nama) as $uid => $pesanan) {
                $paket = $gabung ? [$pesanan] : $pesanan->groupBy('publication_edition_id')->values()->all();
                foreach ($paket as $isi) {
                    $dibuat[] = $this->buatSatu($org[$uid], $isi, $edisi, $set, $oleh);
                }
            }

            return $dibuat;
        });
    }

    private function buatSatu(Organisasi $o, Collection $pesanan, Collection $edisi, Pengaturan $set, ?string $oleh): InvoiceTerbitan
    {
        $tahun = (int) $pesanan->map(fn ($p) => $edisi[$p->publication_edition_id]->year)->max();
        $klasis = $o->klasis();
        $telepon = $pesanan->map(fn ($p) => $p->metadata['public_order']['contact_phone'] ?? null)->filter()->first();
        $inv = InvoiceTerbitan::create([
            'nomor' => $this->nomor($tahun), 'tahun' => $tahun,
            'organization_id' => $o->uid, 'klasis_organization_id' => $klasis->uid,
            'penerima_nama' => $o->nama, 'penerima_jenis' => $o->jenis_nama ?: null,
            'klasis_nama' => $klasis->nama, 'wilayah_nama' => $klasis->induk?->nama,
            'kelas_harga' => ($k = $pesanan->first()->price_class_snapshot) instanceof \BackedEnum ? $k->value : $k, 'kontak_telepon' => $telepon,
            'tanggal' => today(), 'jatuh_tempo' => today()->addDays(max(0, (int) ($set->jatuh_tempo_invoice_hari ?? 30))),
            'total' => (int) $pesanan->sum('subtotal'), 'dibuat_oleh' => $oleh, 'status' => InvoiceTerbitan::TERBIT,
            'jenis' => InvoiceTerbitan::TAGIHAN,
            // Susulan: menagih tambahan atas pesanan yang sebagian sudah ditagih.
            'metadata' => $pesanan->contains(fn ($p) => ($p->susulan_dari ?? 0) > 0) ? ['susulan' => true] : null,
        ]);
        foreach ($pesanan->sortBy(fn ($p) => $edisi[$p->publication_edition_id]->code) as $p) {
            $e = $edisi[$p->publication_edition_id];
            $inv->baris()->create([
                'publication_edition_order_id' => $p->id, 'publication_edition_id' => $e->id, 'kode_edisi' => $e->code,
                'nama_terbitan' => str_contains(mb_strtolower($e->name), mb_strtolower($e->publication->name)) ? $e->name : trim($e->publication->name.' '.$e->name), 'jumlah' => $p->quantity,
                'harga' => (int) $p->unit_price_snapshot, 'subtotal' => (int) $p->subtotal,
            ]);
        }

        return $inv->load('baris');
    }

    /** SL-INV-<tahun>-<6 digit>, berurutan per tahun. */
    public function nomor(int $tahun): string
    {
        DB::table('nomor_invoice_terbitan')->insertOrIgnore(['tahun' => $tahun, 'terakhir' => 0]);
        $baris = DB::table('nomor_invoice_terbitan')->where('tahun', $tahun)->lockForUpdate()->first();
        $n = $baris->terakhir + 1;
        DB::table('nomor_invoice_terbitan')->where('tahun', $tahun)->update(['terakhir' => $n]);

        return sprintf('SL-INV-%d-%06d', $tahun, $n);
    }

    public function batalkan(InvoiceTerbitan $inv, string $alasan, ?string $oleh): void
    {
        DB::transaction(function () use ($inv, $alasan, $oleh) {
            $inv = InvoiceTerbitan::whereKey($inv->id)->lockForUpdate()->firstOrFail();
            if ($inv->batal()) {
                return;
            }
            if ($inv->dibayar > 0) {
                throw ValidationException::withMessages(['invoice' => 'Invoice yang sudah ada pembayarannya tidak bisa dibatalkan.']);
            }
            if (! $inv->kredit() && $inv->notaKredit()->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Invoice ini punya nota kredit aktif. Batalkan nota kreditnya dulu.']);
            }
            $inv->update(['status' => InvoiceTerbitan::BATAL, 'dibatalkan_pada' => now(), 'dibatalkan_oleh' => $oleh, 'alasan_batal' => $alasan]);
            if ($inv->kredit() && $inv->invoice_asal_id) {
                $asal = InvoiceTerbitan::lockForUpdate()->find($inv->invoice_asal_id);
                $asal?->update(['dikreditkan' => max(0, $asal->dikreditkan - $inv->total)]);
            }
        });
    }

    public function catatBayar(InvoiceTerbitan $inv, int $jumlah, string $tanggal, string $metode, ?string $referensi, ?string $catatan, ?string $oleh): void
    {
        DB::transaction(function () use ($inv, $jumlah, $tanggal, $metode, $referensi, $catatan, $oleh) {
            $inv = InvoiceTerbitan::whereKey($inv->id)->lockForUpdate()->firstOrFail();
            if ($inv->batal() || $inv->kredit()) {
                throw ValidationException::withMessages(['jumlah' => $inv->kredit() ? 'Nota kredit tidak menerima pembayaran.' : 'Invoice ini sudah dibatalkan.']);
            }
            if ($jumlah < 1 || $jumlah > $inv->sisa()) {
                throw ValidationException::withMessages(['jumlah' => 'Jumlah harus antara 1 dan sisa tagihan Rp '.number_format($inv->sisa(), 0, ',', '.').'.']);
            }
            $inv->pembayaran()->create(compact('jumlah', 'tanggal', 'metode', 'referensi', 'catatan') + ['dicatat_oleh' => $oleh]);
            $inv->update(['dibayar' => $inv->dibayar + $jumlah]);
        });
    }

    /** Nomor HP untuk tautan WhatsApp: 08xx → 628xx; null bila tidak ada. */
    public static function nomorWa(?string $telepon): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $telepon);
        if ($d === '' || strlen($d) < 9) {
            return null;
        }

        return str_starts_with($d, '0') ? '62'.substr($d, 1) : $d;
    }
}
