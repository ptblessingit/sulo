<?php

namespace App\Domain\Publication\Services;

use App\Domain\Publication\Exceptions\InvalidCongregationPriceClassAssignmentException;
use App\Domain\Publication\Exceptions\PriceClassLockedException;
use App\Enums\PublicationPriceClass;
use App\Models\Organisasi;
use App\Models\PublicationCongregationPriceClass;
use App\Models\PublicationPriceClassLog as Log;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dari SIGET: menetapkan atau menghapus kelas harga Jemaat / C.K. / T.K.
 * Organisasi dirujuk dengan UUID SIGET (organisasi.uid).
 *
 * Kelas yang sudah dikunci tidak bisa diubah atau dikosongkan sampai kuncinya dibuka
 * (dengan alasan). Setiap perubahan, kunci, dan buka kunci dicatat di riwayat.
 */
class CongregationPriceClassAssignmentService
{
    public function assign(string $organizationId, PublicationPriceClass $priceClass, array $metadata = [], ?string $oleh = null, ?string $alasan = null): PublicationCongregationPriceClass
    {
        $organisasi = $this->pemesan($organizationId);
        $ada = PublicationCongregationPriceClass::where('organization_id', $organisasi->uid)->first();
        $this->tolakBilaTerkunci($ada, $organisasi);

        if ($ada?->price_class === $priceClass) {
            return $ada;
        }
        $baru = PublicationCongregationPriceClass::query()->updateOrCreate(
            ['organization_id' => $organisasi->uid],
            ['price_class' => $priceClass, 'metadata' => $metadata],
        );
        $this->catat($organisasi->uid, Log::TETAPKAN, $ada?->price_class, $priceClass, $oleh, $alasan);

        return $baru;
    }

    public function clear(string $organizationId, ?string $oleh = null): void
    {
        $organisasi = $this->pemesan($organizationId);
        $ada = PublicationCongregationPriceClass::where('organization_id', $organisasi->uid)->first();
        if (! $ada) {
            return;
        }
        $this->tolakBilaTerkunci($ada, $organisasi);
        $ada->delete();
        $this->catat($organisasi->uid, Log::KOSONGKAN, $ada->price_class, null, $oleh);
    }

    /**
     * Mengunci kelas harga. Yang belum punya kelas tidak bisa dikunci dan dihitung terpisah.
     *
     * @param  list<string>  $organizationIds
     * @return array{dikunci: int, sudah: int, tanpa_kelas: int}
     */
    public function kunci(array $organizationIds, ?string $oleh = null, string $sumber = PublicationCongregationPriceClass::KUNCI_MANUAL): array
    {
        $oleh ??= auth()->id() ? (string) auth()->id() : null;
        $ids = array_values(array_unique($organizationIds));
        $kelas = PublicationCongregationPriceClass::whereIn('organization_id', $ids)->get();
        $target = $kelas->whereNull('locked_at');

        DB::transaction(function () use ($target, $oleh, $sumber) {
            foreach ($target as $k) {
                $k->update(['locked_at' => now(), 'locked_by' => $oleh, 'lock_source' => $sumber]);
                $this->catat($k->organization_id, Log::KUNCI, null, $k->price_class, $oleh,
                    $sumber === PublicationCongregationPriceClass::KUNCI_BATCH ? 'Otomatis: batch klasis dikunci' : null);
            }
        });

        return ['dikunci' => $target->count(), 'sudah' => $kelas->count() - $target->count(), 'tanpa_kelas' => count($ids) - $kelas->count()];
    }

    /**
     * Membuka kunci. Alasan wajib; izin diperiksa di layar (kelas_harga.buka_kunci).
     *
     * @param  list<string>  $organizationIds
     */
    public function bukaKunci(array $organizationIds, ?string $oleh, string $alasan): int
    {
        $oleh ??= auth()->id() ? (string) auth()->id() : null;
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw new InvalidCongregationPriceClassAssignmentException('Alasan membuka kunci wajib diisi.');
        }
        $target = PublicationCongregationPriceClass::whereIn('organization_id', $organizationIds)->whereNotNull('locked_at')->get();

        DB::transaction(function () use ($target, $oleh, $alasan) {
            foreach ($target as $k) {
                $k->update(['locked_at' => null, 'locked_by' => null, 'lock_source' => null]);
                $this->catat($k->organization_id, Log::BUKA, $k->price_class, $k->price_class, $oleh, mb_substr($alasan, 0, 255));
            }
        });

        return $target->count();
    }

    /** @return Collection<int, Log> terbaru dulu */
    public function riwayat(string $organizationId): Collection
    {
        return Log::with('pengguna')->where('organization_id', $organizationId)->latest('id')->get();
    }

    /**
     * Menetapkan satu kelas ke banyak organisasi sekaligus.
     *
     * @param  list<string>  $organizationIds
     * @return array{ditetapkan: int, dilewati: int, terkunci: int}
     */
    public function assignMany(array $organizationIds, PublicationPriceClass $priceClass, bool $timpa = false, ?string $oleh = null): array
    {
        $terkunci = PublicationCongregationPriceClass::whereIn('organization_id', $organizationIds)->whereNotNull('locked_at')->pluck('organization_id')->all();
        $sudah = $timpa ? [] : array_diff(PublicationCongregationPriceClass::whereIn('organization_id', $organizationIds)->pluck('organization_id')->all(), $terkunci);
        $target = array_values(array_diff($organizationIds, $sudah, $terkunci));

        DB::transaction(function () use ($target, $priceClass, $oleh) {
            foreach ($target as $id) {
                $this->assign($id, $priceClass, ['source' => 'bulk'], $oleh);
            }
        });

        return ['ditetapkan' => count($target), 'dilewati' => count($sudah), 'terkunci' => count($terkunci)];
    }

    /**
     * Dari SIGET: C.K./T.K. mengikuti kelas harga Jemaat induknya.
     *
     * @param  list<string>  $organizationIds
     * @return array{ditetapkan: int, dilewati: int, tanpa_induk: int, bukan_cabang: int, terkunci: int}
     */
    public function assignFromParent(array $organizationIds, bool $timpa = false, ?string $oleh = null): array
    {
        $organisasi = Organisasi::with('induk.kelasHarga', 'kelasHarga')->whereIn('uid', $organizationIds)->get();
        $cabang = $organisasi->filter(fn (Organisasi $o) => in_array($o->jenis, Organisasi::JENIS_CABANG, true));
        $hasil = ['ditetapkan' => 0, 'dilewati' => 0, 'tanpa_induk' => 0, 'bukan_cabang' => $organisasi->count() - $cabang->count(), 'terkunci' => 0];

        DB::transaction(function () use ($cabang, $timpa, $oleh, &$hasil) {
            foreach ($cabang as $o) {
                if ($o->kelasHarga?->terkunci()) {
                    $hasil['terkunci']++;

                    continue;
                }
                if (! $timpa && $o->kelasHarga) {
                    $hasil['dilewati']++;

                    continue;
                }
                $kelasInduk = $o->induk?->kelasHarga?->price_class;
                if (! $kelasInduk) {
                    $hasil['tanpa_induk']++;

                    continue;
                }
                $this->assign($o->uid, $kelasInduk, ['source' => 'bulk-parent'], $oleh);
                $hasil['ditetapkan']++;
            }
        });

        return $hasil;
    }

    private function tolakBilaTerkunci(?PublicationCongregationPriceClass $k, Organisasi $o): void
    {
        if ($k?->terkunci()) {
            throw new PriceClassLockedException("Kelas harga {$o->nama} sudah dikunci. Buka kuncinya dulu (butuh izin dan alasan).");
        }
    }

    private function catat(string $org, string $aksi, ?PublicationPriceClass $dari, ?PublicationPriceClass $ke, ?string $oleh, ?string $alasan = null): void
    {
        Log::create(['organization_id' => $org, 'action' => $aksi, 'from_class' => $dari, 'to_class' => $ke,
            'user_id' => $oleh ?? (auth()->id() ? (string) auth()->id() : null), 'reason' => $alasan]);
    }

    private function pemesan(string $organizationId): Organisasi
    {
        $organisasi = Organisasi::where('uid', $organizationId)->first();

        if (! $organisasi) {
            throw new InvalidCongregationPriceClassAssignmentException('Organisasi tidak ditemukan.');
        }
        if (! in_array($organisasi->jenis, Organisasi::JENIS_PEMESAN, true)) {
            throw new InvalidCongregationPriceClassAssignmentException(sprintf(
                'Klasifikasi harga hanya dapat diberikan kepada Jemaat / C.K. / T.K. Organisasi "%s" berjenis "%s".',
                $organisasi->nama, $organisasi->jenis_nama ?: $organisasi->jenis,
            ));
        }

        return $organisasi;
    }
}
