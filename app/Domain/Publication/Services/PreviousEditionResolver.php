<?php

namespace App\Domain\Publication\Services;

use App\Models\PublicationEdition;

/** Dari SIGET: edisi sebelumnya dari terbitan yang sama (untuk membawa pesanan ke edisi berikutnya). */
final class PreviousEditionResolver
{
    public function resolve(PublicationEdition $edition): ?PublicationEdition
    {
        return PublicationEdition::query()
            ->where('publication_id', $edition->publication_id)
            ->where(fn ($q) => $q->where('year', '<', $edition->year)
                ->orWhere(fn ($q) => $q->where('year', $edition->year)->where('sequence', '<', $edition->sequence)))
            ->orderByDesc('year')
            ->orderByDesc('sequence')
            ->first();
    }
}
