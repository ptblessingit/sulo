<?php

namespace App\Domain\Publication\Services;

use App\Domain\Publication\Exceptions\PublicationPriceNotFoundException;
use App\Enums\PublicationPriceClass;
use App\Models\PublicationCongregationPriceClass;
use App\Models\PublicationEdition;

/** Dari SIGET: kelas harga sebuah jemaat dan harga edisi yang berlaku untuknya. */
class CongregationPriceClassResolver
{
    public function resolve(string $organizationId): ?PublicationPriceClass
    {
        return PublicationCongregationPriceClass::where('organization_id', $organizationId)->first()?->price_class;
    }

    public function isClassified(string $organizationId): bool
    {
        return PublicationCongregationPriceClass::where('organization_id', $organizationId)->exists();
    }

    public function label(string $organizationId): string
    {
        return $this->resolve($organizationId)?->label() ?? 'Belum Diklasifikasi';
    }

    /**
     * Harga satuan edisi untuk jemaat ini (dipakai pesanan di tahap 2).
     *
     * @return array{kelas: PublicationPriceClass, harga: int}
     *
     * @throws PublicationPriceNotFoundException
     */
    public function hargaUntuk(string $organizationId, PublicationEdition $edition): array
    {
        $kelas = $this->resolve($organizationId)
            ?? throw new PublicationPriceNotFoundException('Jemaat ini belum memiliki kelas harga.');
        $harga = $edition->harga($kelas)
            ?? throw new PublicationPriceNotFoundException("Harga {$kelas->label()} untuk edisi {$edition->name} belum ditetapkan.");

        return ['kelas' => $kelas, 'harga' => $harga];
    }
}
