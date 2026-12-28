<?php

namespace App\Domain\Publication\Services;

use App\Domain\Publication\Exceptions\PublicationPriceNotFoundException;
use App\Enums\PublicationOrderBatchStatus as St;
use App\Models\Organisasi;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\PublicationOrderBatch;
use App\Models\PublicationOrderChange;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mengubah atau menambah pesanan satu Jemaat/C.K./T.K. atas permintaan customer.
 *
 * - Batch Draft atau Terverifikasi: jumlah diubah langsung.
 * - Batch Terkunci: jumlah diubah, harga per eksemplar tetap yang sudah dibekukan; subtotal dihitung ulang.
 *   Pesanan baru di batch terkunci langsung dibekukan dengan kelas dan harga saat ini.
 * - Sudah diinvoice: invoice lama tidak diubah. Tambahan ditagih lewat invoice susulan, pengurangan lewat nota kredit
 *   (keduanya diterbitkan Keuangan). Layanan ini hanya mengembalikan dampaknya.
 * Alasan wajib dan tercatat di riwayat perubahan pesanan.
 */
class UbahPesananService
{
    public const SUMBER = 'PERMINTAAN_CUSTOMER';

    public function __construct(
        private readonly BulkOrderEntryService $simpan,
        private readonly PublicationOrderBatchService $batch,
        private readonly CongregationPriceClassResolver $harga,
        private readonly InvoiceTerbitanService $invoice,
    ) {}

    /**
     * @return array{lama: int, baru: int, status_batch: St, harga: ?int, tertagih: int, dampak: ?string, selisih_eks: int, selisih_rp: ?int}
     */
    public function ubah(PublicationEdition $edisi, string $orgUid, int $jumlah, string $alasan, ?string $oleh = null, string $sumber = self::SUMBER): array
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw ValidationException::withMessages(['alasan' => 'Alasan atau isi permintaan customer wajib diisi.']);
        }
        if ($jumlah < 0 || $jumlah > 100000) {
            throw ValidationException::withMessages(['jumlah' => 'Jumlah harus antara 0 dan 100.000.']);
        }
        $org = Organisasi::with('induk.induk')->where('uid', $orgUid)->whereIn('jenis', Organisasi::JENIS_PEMESAN)->first()
            ?? throw ValidationException::withMessages(['organisasi' => 'Jemaat / C.K. / T.K. tidak ditemukan.']);
        $klasis = $org->klasis() ?? throw ValidationException::withMessages(['organisasi' => "{$org->nama} belum jelas klasisnya di data SIMPEG."]);

        return DB::transaction(function () use ($edisi, $org, $klasis, $jumlah, $alasan, $oleh, $sumber) {
            $b = $this->batch->getOrCreate($edisi, $klasis->uid);
            $b = PublicationOrderBatch::whereKey($b->id)->lockForUpdate()->first();
            $ada = PublicationEditionOrder::where('publication_edition_id', $edisi->id)->where('organization_id', $org->uid)->lockForUpdate()->first();
            $lama = (int) ($ada?->quantity ?? 0);
            if ($ada === null && $jumlah === 0) {
                throw ValidationException::withMessages(['jumlah' => "{$org->nama} belum memesan {$edisi->code}; isi jumlah lebih dari 0."]);
            }
            if ($lama === $jumlah) {
                throw ValidationException::withMessages(['jumlah' => "Jumlah pesanan {$org->nama} sudah {$jumlah}."]);
            }

            $order = $this->simpan->save($edisi, [$org->uid => $jumlah], $klasis->uid, $sumber, abaikanKunci: true, alasan: $alasan)[$org->uid];

            if ($b->status === St::Locked) {
                // Harga tetap: pakai yang sudah dibekukan; pesanan baru dibekukan sekarang.
                if ($order->unit_price_snapshot === null) {
                    try {
                        ['kelas' => $kelas, 'harga' => $harga] = $this->harga->hargaUntuk($org->uid, $edisi->loadMissing('prices'));
                    } catch (PublicationPriceNotFoundException $e) {
                        throw ValidationException::withMessages(['jumlah' => "Batch klasis {$klasis->nama} sudah dikunci, tetapi harga untuk {$org->nama} belum bisa dihitung: {$e->getMessage()}"]);
                    }
                    $order->forceFill(['price_class_snapshot' => $kelas->value, 'unit_price_snapshot' => $harga,
                        'verified_at' => now(), 'verified_by' => $oleh]);
                }
                $order->forceFill(['subtotal' => (int) $order->unit_price_snapshot * $jumlah])->save();
            }

            $tertagih = $this->invoice->tertagih([$order->id])[$order->id] ?? 0;
            $hargaSatuan = $order->unit_price_snapshot !== null ? (int) $order->unit_price_snapshot : null;
            $selisih = $jumlah - $tertagih;
            $dampak = match (true) {
                $tertagih === 0 => null,
                $selisih > 0 => 'susulan',
                $selisih < 0 => 'kredit',
                default => null,
            };

            return ['lama' => $lama, 'baru' => $jumlah, 'status_batch' => $b->status, 'harga' => $hargaSatuan, 'tertagih' => $tertagih,
                'dampak' => $dampak, 'selisih_eks' => $selisih, 'selisih_rp' => $hargaSatuan !== null ? $hargaSatuan * $selisih : null];
        });
    }

    /** Ringkasan untuk formulir: status batch, harga tetap, dan yang sudah ditagih. */
    public function keadaan(PublicationEdition $edisi, string $orgUid): array
    {
        $org = Organisasi::with('induk.induk')->where('uid', $orgUid)->first();
        $klasis = $org?->klasis();
        $b = $klasis ? PublicationOrderBatch::where('publication_edition_id', $edisi->id)->where('klasis_organization_id', $klasis->uid)->first() : null;
        $order = PublicationEditionOrder::where('publication_edition_id', $edisi->id)->where('organization_id', $orgUid)->first();

        return [
            'jumlah' => (int) ($order?->quantity ?? 0),
            'status_batch' => $b?->status ?? St::Draft,
            'harga' => $order?->unit_price_snapshot !== null ? (int) $order->unit_price_snapshot : null,
            'tertagih' => $order ? ($this->invoice->tertagih([$order->id])[$order->id] ?? 0) : 0,
        ];
    }

    /** @return Collection<int, PublicationOrderChange> terbaru dulu */
    public function riwayat(PublicationEditionOrder $order): Collection
    {
        return PublicationOrderChange::where('publication_edition_order_id', $order->id)->orderByDesc('created_at')->get();
    }
}
