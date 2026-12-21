<?php

namespace App\Domain\Publication\Services;

use App\Enums\PublicationOrderBatchStatus as St;
use App\Models\InvoiceTerbitan;
use App\Models\InvoiceTerbitanBaris;
use App\Models\Organisasi;
use App\Models\PublicationCongregationPriceClass;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\PublicationOrderBatch;

/**
 * Berapa yang harus dibayar setiap Jemaat/C.K./T.K. untuk satu tahun, sebelum dan sesudah invoice.
 * Pesanan dari batch terkunci memakai harga yang dibekukan; yang belum dikunci dihitung dengan kelas dan
 * harga saat ini dan ditandai "perkiraan".
 */
class TagihanJemaatService
{
    /** @var array<int, array<string, array>> */
    private array $cache = [];

    /** @return array<string, array> uid organisasi => rincian */
    public function semua(int $tahun): array
    {
        if (isset($this->cache[$tahun])) {
            return $this->cache[$tahun];
        }
        $edisi = PublicationEdition::with(['publication', 'prices'])->where('year', $tahun)->orderBy('code')->get()->keyBy('id');
        // Termasuk pesanan yang dikurangi menjadi 0 setelah ditagih (perlu nota kredit).
        $pesanan = PublicationEditionOrder::whereIn('publication_edition_id', $edisi->keys())
            ->where(fn ($q) => $q->where('quantity', '>', 0)->orWhereIn('id', InvoiceTerbitanBaris::select('publication_edition_order_id')))->get();
        $uid = $pesanan->pluck('organization_id')->unique();
        $org = Organisasi::with('induk.induk.induk')->whereIn('uid', $uid)->get()->keyBy('uid');
        $kelas = PublicationCongregationPriceClass::whereIn('organization_id', $uid)->get()->keyBy('organization_id');
        $kunci = PublicationOrderBatch::whereIn('publication_edition_id', $edisi->keys())->where('status', St::Locked->value)->get()
            ->map(fn ($b) => $b->publication_edition_id.'|'.$b->klasis_organization_id)->flip();
        $tertagih = app(InvoiceTerbitanService::class)->tertagih($pesanan->pluck('id'));
        $inv = InvoiceTerbitan::where('tahun', $tahun)->where('status', InvoiceTerbitan::TERBIT)->whereIn('organization_id', $uid)->get()->groupBy('organization_id');

        $hasil = [];
        foreach ($pesanan->groupBy('organization_id') as $u => $rows) {
            $o = $org->get($u);
            $k = $o?->klasis();
            $baris = [];
            foreach ($rows->sortBy(fn ($r) => $edisi[$r->publication_edition_id]->code) as $r) {
                $e = $edisi[$r->publication_edition_id];
                $dikunci = $k && $kunci->has($e->id.'|'.$k->uid) && $r->unit_price_snapshot !== null;
                $kls = $dikunci ? $r->price_class_snapshot : $kelas->get($u)?->price_class;
                $harga = $dikunci ? (int) $r->unit_price_snapshot : ($kls ? $e->harga($kls) : null);
                $t = $tertagih[$r->id] ?? 0;
                if ((int) $r->quantity === 0 && $t === 0) {
                    continue;
                }
                $baris[] = [
                    'order_id' => $r->id, 'edisi_id' => $e->id, 'kode' => $e->code, 'nama' => $e->name, 'jumlah' => (int) $r->quantity,
                    'kelas' => $kls?->value, 'harga' => $harga, 'subtotal' => $harga === null ? null : $harga * (int) $r->quantity,
                    'dikunci' => $dikunci, 'tertagih' => $t, 'diinvoice' => $t > 0 && $t >= (int) $r->quantity,
                    // Diubah setelah ditagih: tambahan (susulan) atau pengurangan (nota kredit).
                    'susulan_eks' => $t > 0 && $dikunci ? max(0, (int) $r->quantity - $t) : 0,
                    'kredit_eks' => max(0, $t - (int) $r->quantity),
                    'kredit_rp' => max(0, $t - (int) $r->quantity) * (int) $r->unit_price_snapshot,
                ];
            }
            $daftarInv = $inv->get($u, collect());
            $hasil[$u] = [
                'uid' => $u, 'nama' => $o?->nama ?? '(tidak ditemukan)', 'klasis' => $k?->nama, 'klasis_uid' => $k?->uid, 'klasis_id' => $k?->id,
                'kelas' => $kelas->get($u)?->price_class?->value, 'baris' => $baris,
                'total' => array_sum(array_map(fn ($b) => (int) $b['subtotal'], $baris)),
                'lengkap' => collect($baris)->every(fn ($b) => $b['harga'] !== null),
                // Alasan bila belum lengkap: kelas jemaat kosong, atau harga edisi belum diisi.
                'tanpa_kelas' => collect($baris)->contains(fn ($b) => $b['kelas'] === null),
                'edisi_tanpa_harga' => collect($baris)->filter(fn ($b) => $b['kelas'] !== null && $b['harga'] === null)->pluck('kode')->values()->all(),
                'perkiraan' => collect($baris)->contains(fn ($b) => ! $b['dikunci']),
                'siap_invoice' => collect($baris)->contains(fn ($b) => $b['dikunci'] && $b['jumlah'] > $b['tertagih']),
                'semua_diinvoice' => collect($baris)->every(fn ($b) => $b['diinvoice']) && collect($baris)->sum('kredit_eks') === 0,
                'susulan_eks' => (int) collect($baris)->sum('susulan_eks'),
                'kredit_eks' => (int) collect($baris)->sum('kredit_eks'), 'kredit_rp' => (int) collect($baris)->sum('kredit_rp'),
                // Tagihan bersih: invoice aktif dikurangi nota kreditnya.
                'diinvoice' => (int) $daftarInv->where('jenis', InvoiceTerbitan::TAGIHAN)->sum(fn ($i) => $i->tagihanBersih()),
                'dibayar' => (int) $daftarInv->sum('dibayar'),
                'lebih_bayar' => (int) $daftarInv->sum(fn ($i) => $i->lebihBayar()),
                'invoice' => $daftarInv->sortBy('nomor')->pluck('nomor', 'id')->all(),
            ];
        }

        return $this->cache[$tahun] = $hasil;
    }

    public function satu(int $tahun, string $uid): ?array
    {
        return $this->semua($tahun)[$uid] ?? null;
    }
}
