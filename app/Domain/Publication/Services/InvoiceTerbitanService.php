<?php

namespace App\Domain\Publication\Services;

use App\Enums\PublicationOrderBatchStatus as St;
use App\Models\InvoiceTerbitan;
use App\Models\InvoiceTerbitanBaris;
use App\Models\Organisasi;
use App\Models\Pengaturan;
use App\Models\PublicationEdition;
use App\Models\PublicationOrderBatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menerbitkan invoice PT SULO dari batch klasis yang sudah dikunci.
 * Per edisi: satu invoice per tempat pelayanan per edisi. Gabungan: satu invoice per tempat pelayanan berisi
 * beberapa edisi. Pesanan yang sudah ada di invoice aktif tidak ditagih dua kali.
 */
class InvoiceTerbitanService
{
    public function __construct(private readonly BatchKlasisService $batch) {}

    /** Pesanan dari batch terkunci yang belum ada di invoice aktif, dikelompokkan per tempat pelayanan. */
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
        $sudah = InvoiceTerbitanBaris::whereIn('publication_edition_order_id', $hasil->pluck('id'))
            ->whereHas('invoice', fn ($q) => $q->where('status', InvoiceTerbitan::TERBIT))->pluck('publication_edition_order_id')->all();

        return $hasil->reject(fn ($o) => in_array($o->id, $sudah, true))->groupBy('organization_id');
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
            $inv->update(['status' => InvoiceTerbitan::BATAL, 'dibatalkan_pada' => now(), 'dibatalkan_oleh' => $oleh, 'alasan_batal' => $alasan]);
        });
    }

    public function catatBayar(InvoiceTerbitan $inv, int $jumlah, string $tanggal, string $metode, ?string $referensi, ?string $catatan, ?string $oleh): void
    {
        DB::transaction(function () use ($inv, $jumlah, $tanggal, $metode, $referensi, $catatan, $oleh) {
            $inv = InvoiceTerbitan::whereKey($inv->id)->lockForUpdate()->firstOrFail();
            if ($inv->batal()) {
                throw ValidationException::withMessages(['jumlah' => 'Invoice ini sudah dibatalkan.']);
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
