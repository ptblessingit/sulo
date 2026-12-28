<?php

namespace App\Domain\Publication\Services;

use App\Enums\PublicationOrderBatchStatus as St;
use App\Enums\PublicationPriceClass;
use App\Models\InvoiceTerbitan;
use App\Models\InvoiceTerbitanBaris;
use App\Models\Organisasi;
use App\Models\PublicationCongregationPriceClass;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\PublicationOrderBatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi dan kunci pesanan satu klasis untuk satu edisi.
 * Saat dikunci, kelas dan harga tiap jemaat dibekukan ke pesanan (snapshot), lalu batch siap ditagih.
 * Batch yang sudah dikunci tidak bisa diubah lewat input massal maupun formulir publik.
 */
class BatchKlasisService
{
    /** @var array<string, array<string, string>> uid organisasi → uid klasis, per edisi */
    private array $petaKlasis = [];

    public function __construct(private readonly CongregationPriceClassResolver $harga) {}

    /** Pesanan (jumlah > 0) yang termasuk batch: tempat pelayanan yang klasisnya klasis batch. */
    public function pesanan(PublicationOrderBatch $b): Collection
    {
        $peta = $this->peta($b->publication_edition_id);

        return PublicationEditionOrder::where('publication_edition_id', $b->publication_edition_id)->where('quantity', '>', 0)->get()
            ->filter(fn ($o) => ($peta[$o->organization_id] ?? null) === $b->klasis_organization_id)->values();
    }

    /**
     * Semua pesanan (jumlah > 0) satu edisi, dikelompokkan per klasis, dalam satu query.
     * Untuk ringkasan banyak batch sekaligus (halaman Invoice).
     *
     * @return Collection<string, Collection<int, PublicationEditionOrder>>
     */
    public function pesananPerKlasis(string $edisiId): Collection
    {
        $peta = $this->peta($edisiId);

        return PublicationEditionOrder::where('publication_edition_id', $edisiId)->where('quantity', '>', 0)->get()
            ->groupBy(fn ($o) => $peta[$o->organization_id] ?? '');
    }

    /** @return array<string, string> */
    private function peta(string $edisiId): array
    {
        return $this->petaKlasis[$edisiId] ??= Organisasi::with('induk.induk')
            ->whereIn('uid', PublicationEditionOrder::where('publication_edition_id', $edisiId)->select('organization_id'))
            ->get()->mapWithKeys(fn (Organisasi $o) => [$o->uid => $o->klasis()?->uid])->filter()->all();
    }

    /** Nama tempat pelayanan di batch yang belum punya kelas harga. */
    public function tanpaKelas(PublicationOrderBatch $b): Collection
    {
        $uid = $this->pesanan($b)->pluck('organization_id')->filter(fn ($id) => ! $this->harga->isClassified($id));

        return Organisasi::whereIn('uid', $uid)->orderBy('nama')->pluck('nama');
    }

    public function verifikasi(PublicationOrderBatch $b, ?string $oleh): PublicationOrderBatch
    {
        return DB::transaction(function () use ($b, $oleh) {
            $b = PublicationOrderBatch::whereKey($b->id)->lockForUpdate()->firstOrFail();
            if ($b->status !== St::Draft) {
                throw ValidationException::withMessages(['batch' => 'Hanya batch Draft yang bisa diverifikasi.']);
            }
            if ($this->pesanan($b)->isEmpty()) {
                throw ValidationException::withMessages(['batch' => 'Batch ini belum berisi pesanan.']);
            }
            $b->update(['status' => St::Verified, 'verified_at' => now(), 'verified_by' => $oleh]);

            return $b;
        });
    }

    /** Mengunci batch dan membekukan kelas serta harga ke setiap pesanan. */
    public function kunci(PublicationOrderBatch $b, ?string $oleh): PublicationOrderBatch
    {
        return DB::transaction(function () use ($b, $oleh) {
            $b = PublicationOrderBatch::whereKey($b->id)->lockForUpdate()->firstOrFail();
            if ($b->status === St::Locked) {
                throw ValidationException::withMessages(['batch' => 'Batch sudah dikunci.']);
            }
            $edisi = PublicationEdition::with('prices')->findOrFail($b->publication_edition_id);
            if (! $edisi->hargaLengkap()) {
                throw ValidationException::withMessages(['batch' => "Harga Kelas Kota dan Kelas Desa edisi {$edisi->code} belum lengkap."]);
            }
            $tanpa = $this->tanpaKelas($b);
            if ($tanpa->isNotEmpty()) {
                throw ValidationException::withMessages(['batch' => 'Belum punya kelas harga: '.$tanpa->take(5)->implode(', ')
                    .($tanpa->count() > 5 ? ' dan '.($tanpa->count() - 5).' lainnya' : '').'.']);
            }
            $pesanan = $this->pesanan($b);
            if ($pesanan->isEmpty()) {
                throw ValidationException::withMessages(['batch' => 'Batch ini belum berisi pesanan.']);
            }
            // Pesanan yang sudah ditagih (mis. invoice lama yang dipulihkan) memakai harga dan kelas di invoicenya.
            $tertagih = InvoiceTerbitanBaris::query()->join('invoice_terbitan as i', 'i.id', '=', 'invoice_terbitan_baris.invoice_terbitan_id')
                ->whereIn('publication_edition_order_id', $pesanan->pluck('id'))->where('i.status', InvoiceTerbitan::TERBIT)->where('i.jenis', InvoiceTerbitan::TAGIHAN)
                ->orderBy('i.nomor')->get(['publication_edition_order_id', 'harga', 'i.kelas_harga'])->keyBy('publication_edition_order_id');
            foreach ($pesanan as $o) {
                $t = $tertagih->get($o->id);
                ['kelas' => $kelas, 'harga' => $harga] = $t && PublicationPriceClass::tryFrom((string) $t->kelas_harga)
                    ? ['kelas' => PublicationPriceClass::from($t->kelas_harga), 'harga' => (int) $t->harga]
                    : $this->harga->hargaUntuk($o->organization_id, $edisi);
                $o->update(['price_class_snapshot' => $kelas->value, 'unit_price_snapshot' => $harga, 'subtotal' => $harga * $o->quantity,
                    'verified_at' => $o->verified_at ?? now(), 'verified_by' => $o->verified_by ?? $oleh]);
            }
            // Kelas yang sudah dipakai untuk membekukan harga ikut dikunci.
            app(CongregationPriceClassAssignmentService::class)->kunci($pesanan->pluck('organization_id')->all(), $oleh, PublicationCongregationPriceClass::KUNCI_BATCH);
            $b->update(['status' => St::Locked, 'locked_at' => now(), 'locked_by' => $oleh,
                'verified_at' => $b->verified_at ?? now(), 'verified_by' => $b->verified_by ?? $oleh]);

            return $b;
        });
    }

    /** Kembali ke Draft. Ditolak bila sudah ada invoice aktif dari batch ini. */
    public function bukaKembali(PublicationOrderBatch $b, ?string $oleh, string $alasan): PublicationOrderBatch
    {
        return DB::transaction(function () use ($b, $oleh, $alasan) {
            $b = PublicationOrderBatch::whereKey($b->id)->lockForUpdate()->firstOrFail();
            $ids = $this->pesanan($b)->pluck('id');
            $adaInvoice = InvoiceTerbitanBaris::whereIn('publication_edition_order_id', $ids)
                ->whereHas('invoice', fn ($q) => $q->where('status', InvoiceTerbitan::TERBIT))->exists();
            if ($adaInvoice) {
                throw ValidationException::withMessages(['batch' => 'Sudah ada invoice dari batch ini. Batalkan invoicenya dulu.']);
            }
            PublicationEditionOrder::whereIn('id', $ids)->update(['price_class_snapshot' => null, 'unit_price_snapshot' => null, 'subtotal' => null]);
            $b->update(['status' => St::Draft, 'verified_at' => null, 'verified_by' => null, 'locked_at' => null, 'locked_by' => null,
                'reopened_at' => now(), 'reopened_by' => $oleh, 'reopen_reason' => $alasan]);

            return $b;
        });
    }
}
