<?php

namespace App\Domain\Publication\Services;

use App\Enums\PublicationEditionStatus;
use App\Enums\PublicationOrderBatchStatus;
use App\Models\Organisasi;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\PublicationOrderBatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Formulir pesanan publik /pesan-terbitan, dipindah dari SIGET
 * (SharedPublicationOrderService + PublicPublicationOrderService) ke salinan organisasi SULO.
 * Satu pesanan per tempat pelayanan per edisi; perubahan hanya lewat petugas.
 */
class PesananPublikService
{
    public const SUMBER = 'PUBLIC_ORDER_FORM';

    private const JENIS = [
        'congregation' => ['CONGREGATION', 'Jemaat'],
        'branch_congregation' => ['BRANCH_CONGREGATION', 'C.K.'],
        'worship_place' => ['WORSHIP_PLACE', 'T.K.'],
    ];

    public function __construct(
        private readonly BulkOrderEntryService $bulk,
        private readonly PublicationOrderBatchService $batches,
    ) {}

    /** @return Collection<string, PublicationEdition> kunci 'mj' dan 'rh' */
    public function edisi(): Collection
    {
        $hasil = collect();
        foreach (['mj' => 'MJ', 'rh' => 'RH'] as $kunci => $kodeTerbitan) {
            $edisi = PublicationEdition::query()->with('publication')
                ->where('code', config('terbitan.pesanan_publik.'.$kunci))
                ->whereHas('publication', fn ($query) => $query->where('code', $kodeTerbitan)->where('is_active', true))
                ->first();
            abort_unless($edisi, 404, 'Edisi pemesanan belum tersedia.');
            $hasil->put($kunci, $edisi);
        }

        return $hasil;
    }

    /** Semua Jemaat, C.K., dan T.K. aktif yang klasisnya jelas. Hanya kolom yang aman untuk publik. */
    public function tempat(): Collection
    {
        return Organisasi::query()->with('induk.induk')
            ->whereIn('jenis', Organisasi::JENIS_PEMESAN)->where('aktif', true)
            ->orderBy('nama')->get()
            ->map(function (Organisasi $o) {
                $klasis = $this->klasisAktif($o);
                if (! $klasis) {
                    return null;
                }
                [$kode, $label] = self::JENIS[$o->jenis];

                return (object) [
                    'id' => $o->uid,
                    'official_name' => $o->nama,
                    'type_code' => $kode,
                    'type_label' => $label,
                    'parent_label' => $o->jenis === Organisasi::JENIS_JEMAAT ? '' : (string) $o->induk?->nama,
                    'klasis_id' => $klasis->uid,
                    'klasis_label' => $klasis->nama,
                ];
            })->filter()->values();
    }

    /** Klasis untuk tempat pelayanan yang boleh memesan; null bila tempat atau induknya tidak aktif/tidak jelas. */
    public function klasisAktif(Organisasi $o): ?Organisasi
    {
        if (! $o->aktif || ! in_array($o->jenis, Organisasi::JENIS_PEMESAN, true)) {
            return null;
        }
        if (in_array($o->jenis, Organisasi::JENIS_CABANG, true)) {
            $jemaat = $o->induk;
            if (! $jemaat || ! $jemaat->aktif || $jemaat->jenis !== Organisasi::JENIS_JEMAAT) {
                return null;
            }
            $klasis = $jemaat->induk;
        } else {
            $klasis = $o->induk;
        }

        return $klasis && $klasis->aktif && ! in_array($klasis->jenis, Organisasi::JENIS_PEMESAN, true) ? $klasis : null;
    }

    private function organisasi(string $uid): array
    {
        $o = Organisasi::with('induk.induk')->where('uid', $uid)->first();
        $klasis = $o ? $this->klasisAktif($o) : null;
        abort_unless($klasis, 404);

        return [$o, $klasis];
    }

    /** Status pesanan tempat pelayanan untuk setiap edisi. Nomor HP dan alamat tidak pernah keluar dari sini. */
    public function ringkasan(string $uid, Collection $edisi): array
    {
        [$o, $klasis] = $this->organisasi($uid);
        $ids = $edisi->map(fn ($e) => $e->id)->values()->all();
        $pesanan = PublicationEditionOrder::where('organization_id', $uid)->whereIn('publication_edition_id', $ids)->get()->keyBy('publication_edition_id');
        $batch = PublicationOrderBatch::where('klasis_organization_id', $klasis->uid)->whereIn('publication_edition_id', $ids)->get()->keyBy('publication_edition_id');

        $items = [];
        foreach ($edisi as $kunci => $e) {
            $p = $pesanan->get($e->id);
            $b = $batch->get($e->id);
            $bisa = $p === null && $e->status === PublicationEditionStatus::OpenForOrder
                && ($b === null || $b->status === PublicationOrderBatchStatus::Draft);
            $nama = trim((string) ($p?->metadata['public_order']['contact_name'] ?? ''));
            $items[$kunci] = [
                'exists' => $p !== null,
                'can_order' => $bisa,
                'quantity' => $p ? (int) $p->quantity : null,
                'ordered_by' => $p ? ($nama !== '' ? $nama : 'Petugas Terbitan') : null,
                'recorded_date' => $p?->created_at?->timezone('Asia/Makassar')->format('d/m/Y'),
                'message' => $p ? 'Sudah dipesan' : ($bisa ? 'Belum dipesan' : 'Pemesanan ditutup'),
            ];
        }

        return ['organization' => $o->nama, 'klasis_id' => $klasis->uid, 'items' => $items];
    }

    /** Mencatat pesanan baru. Diperiksa ulang di dalam transaksi dengan kunci baris. */
    public function kirim(string $uid, array $data): array
    {
        return DB::transaction(function () use ($uid, $data) {
            // Antrekan kiriman untuk tempat yang sama, termasuk pesanan pertama.
            Organisasi::where('uid', $uid)->lockForUpdate()->firstOrFail();
            [$o, $klasis] = $this->organisasi($uid);

            $dipilih = [];
            foreach ($this->edisi() as $kunci => $e) {
                $jumlah = (int) ($data[$kunci.'_quantity'] ?? 0);
                if ($jumlah > 0) {
                    $dipilih[$kunci] = [$e, $jumlah];
                }
            }
            if ($dipilih === []) {
                throw ValidationException::withMessages(['order' => 'Isi jumlah minimal satu terbitan.']);
            }

            $nomor = 'PSN-'.Str::upper((string) Str::ulid());
            $items = [];
            // Urutan tetap MJ lalu RH supaya urutan kunci selalu sama.
            foreach ($dipilih as [$e, $jumlah]) {
                $e = PublicationEdition::whereKey($e->id)->lockForUpdate()->firstOrFail();
                if ($e->status !== PublicationEditionStatus::OpenForOrder) {
                    throw ValidationException::withMessages(['order' => 'Pemesanan edisi '.$e->code.' sudah ditutup.']);
                }
                $b = $this->batches->getOrCreate($e, $klasis->uid);
                $b = PublicationOrderBatch::whereKey($b->id)->lockForUpdate()->firstOrFail();
                if ($b->status !== PublicationOrderBatchStatus::Draft) {
                    throw ValidationException::withMessages(['order' => 'Pesanan Klasis sudah diverifikasi/dikunci. Hubungi petugas.']);
                }
                if (PublicationEditionOrder::where('publication_edition_id', $e->id)->where('organization_id', $uid)->exists()) {
                    throw ValidationException::withMessages(['order' => 'Pesanan '.$e->code.' sudah tercatat. Hubungi petugas untuk perubahan.']);
                }
                $p = $this->bulk->save($e, [$uid => $jumlah], $klasis->uid, self::SUMBER)[$uid];
                $p->update(['metadata' => [...($p->metadata ?? []), 'public_order' => [
                    'receipt' => $nomor,
                    'contact_name' => $data['contact_name'],
                    'contact_phone' => $data['contact_phone'],
                    'delivery_address' => $data['delivery_address'],
                    'notes' => $data['notes'] ?? null,
                    'source' => self::SUMBER,
                    'submitted_at' => now()->toIso8601String(),
                ]]]);
                $items[] = ['edition' => $e->code.' — '.$e->name, 'quantity' => $jumlah];
            }

            return ['number' => $nomor, 'organization' => $o->nama, 'contact_name' => $data['contact_name'], 'items' => $items];
        }, 3);
    }
}
