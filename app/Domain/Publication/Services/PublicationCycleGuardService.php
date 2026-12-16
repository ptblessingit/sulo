<?php

namespace App\Domain\Publication\Services;

use App\Domain\Publication\Exceptions\PublicationCycleChangeNotAllowedException;
use App\Enums\PublicationCycleType;
use App\Models\Publication;

/** Dari SIGET: siklus dan jumlah edisi per tahun tidak boleh berubah setelah terbitan punya edisi. */
class PublicationCycleGuardService
{
    public function validate(Publication $publication, string|PublicationCycleType $newCycleType, int $newEditionsPerYear): void
    {
        if (! $publication->exists || ! $publication->editions()->exists()) {
            return;
        }

        $baru = $newCycleType instanceof PublicationCycleType ? $newCycleType : PublicationCycleType::from($newCycleType);

        if ($publication->cycle_type !== $baru || (int) $publication->editions_per_year !== $newEditionsPerYear) {
            throw new PublicationCycleChangeNotAllowedException(
                'Siklus terbitan dan jumlah edisi per tahun tidak dapat diubah karena terbitan sudah memiliki edisi.'
            );
        }
    }
}
