<?php

namespace App\Domain\Publication\Services;

use App\Enums\PublicationOrderBatchStatus;
use App\Models\PublicationEdition;
use App\Models\PublicationOrderBatch;

/** Dari SIGET: batch pesanan per (edisi, klasis). Verifikasi dan penguncian menyusul di tahap 2 berikutnya. */
class PublicationOrderBatchService
{
    public function getOrCreate(PublicationEdition $edition, string $klasisOrganizationId): PublicationOrderBatch
    {
        return PublicationOrderBatch::query()->firstOrCreate(
            ['publication_edition_id' => $edition->id, 'klasis_organization_id' => $klasisOrganizationId],
            ['status' => PublicationOrderBatchStatus::Draft],
        );
    }
}
