<?php

namespace App\Domain\Publication\Services;

use App\Domain\Publication\Exceptions\InvalidCongregationPriceClassAssignmentException;
use App\Enums\PublicationPriceClass;
use App\Models\Organisasi;
use App\Models\PublicationCongregationPriceClass;
use Illuminate\Support\Facades\DB;

/**
 * Dari SIGET: menetapkan atau menghapus kelas harga Jemaat / C.K. / T.K.
 * Organisasi dirujuk dengan UUID SIGET (organisasi.siget_id).
 */
class CongregationPriceClassAssignmentService
{
    public function assign(string $organizationId, PublicationPriceClass $priceClass, array $metadata = []): PublicationCongregationPriceClass
    {
        $organisasi = $this->pemesan($organizationId);

        return PublicationCongregationPriceClass::query()->updateOrCreate(
            ['organization_id' => $organisasi->siget_id],
            ['price_class' => $priceClass, 'metadata' => $metadata],
        );
    }

    public function clear(string $organizationId): void
    {
        $this->pemesan($organizationId);
        PublicationCongregationPriceClass::query()->where('organization_id', $organizationId)->delete();
    }

    /**
     * Menetapkan satu kelas ke banyak organisasi sekaligus.
     *
     * @param  list<string>  $organizationIds
     * @return array{ditetapkan: int, dilewati: int}
     */
    public function assignMany(array $organizationIds, PublicationPriceClass $priceClass, bool $timpa = false): array
    {
        $sudah = $timpa ? [] : PublicationCongregationPriceClass::whereIn('organization_id', $organizationIds)->pluck('organization_id')->all();
        $target = array_values(array_diff($organizationIds, $sudah));

        DB::transaction(function () use ($target, $priceClass) {
            foreach ($target as $id) {
                $this->assign($id, $priceClass, ['source' => 'bulk']);
            }
        });

        return ['ditetapkan' => count($target), 'dilewati' => count($sudah)];
    }

    /**
     * Dari SIGET: C.K./T.K. mengikuti kelas harga Jemaat induknya.
     *
     * @param  list<string>  $organizationIds
     * @return array{ditetapkan: int, dilewati: int, tanpa_induk: int, bukan_cabang: int}
     */
    public function assignFromParent(array $organizationIds, bool $timpa = false): array
    {
        $organisasi = Organisasi::with('induk.kelasHarga', 'kelasHarga')->whereIn('siget_id', $organizationIds)->get();
        $cabang = $organisasi->filter(fn (Organisasi $o) => in_array($o->jenis, Organisasi::JENIS_CABANG, true));
        $hasil = ['ditetapkan' => 0, 'dilewati' => 0, 'tanpa_induk' => 0, 'bukan_cabang' => $organisasi->count() - $cabang->count()];

        DB::transaction(function () use ($cabang, $timpa, &$hasil) {
            foreach ($cabang as $o) {
                if (! $timpa && $o->kelasHarga) {
                    $hasil['dilewati']++;

                    continue;
                }
                $kelasInduk = $o->induk?->kelasHarga?->price_class;
                if (! $kelasInduk) {
                    $hasil['tanpa_induk']++;

                    continue;
                }
                $this->assign($o->siget_id, $kelasInduk, ['source' => 'bulk-parent']);
                $hasil['ditetapkan']++;
            }
        });

        return $hasil;
    }

    private function pemesan(string $organizationId): Organisasi
    {
        $organisasi = Organisasi::where('siget_id', $organizationId)->first();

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
