<?php

namespace App\Domain\Publication\Services;

use App\Domain\Publication\Exceptions\PublicationOrderBatchLockedException;
use App\Enums\PublicationOrderBatchStatus;
use App\Enums\PublicationOrderChangeType;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionOrder;
use App\Models\PublicationOrderBatch;
use App\Models\PublicationOrderChange;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Dari SIGET: menyimpan jumlah pesanan beberapa jemaat untuk satu edisi.
 *
 * - Jumlah sebelumnya diambil dari edisi sebelumnya bila terbitan "membawa pesanan".
 * - Jenis perubahan (baru/bertambah/berkurang/tetap) dihitung dari jumlah sebelumnya.
 * - Setiap perubahan jumlah dicatat di publication_order_changes.
 * - Batch klasis yang sudah diverifikasi atau dikunci tidak dapat diubah.
 */
final class BulkOrderEntryService
{
    public function __construct(private readonly PreviousEditionResolver $previousEditionResolver) {}

    /**
     * @param  array<string, int>  $quantities  organization_id (UUID SIGET) => jumlah
     * @return array<string, PublicationEditionOrder>
     */
    public function save(PublicationEdition $edition, array $quantities, ?string $klasisOrganizationId = null, string $source = 'BULK_ORDER_ENTRY',
        bool $abaikanKunci = false, ?string $alasan = null): array
    {
        return DB::transaction(function () use ($edition, $quantities, $klasisOrganizationId, $source, $abaikanKunci, $alasan) {
            // Ubah atas permintaan customer (UbahPesananService) boleh menembus batch terverifikasi/terkunci.
            if ($klasisOrganizationId !== null && ! $abaikanKunci) {
                $batch = PublicationOrderBatch::query()
                    ->where('publication_edition_id', $edition->id)
                    ->where('klasis_organization_id', $klasisOrganizationId)
                    ->lockForUpdate()->first();
                if ($batch !== null && $batch->status !== PublicationOrderBatchStatus::Draft) {
                    throw new PublicationOrderBatchLockedException(
                        'Pesanan Klasis yang sudah diverifikasi atau dikunci tidak dapat diubah. Buka kembali batch ke Draft terlebih dahulu.'
                    );
                }
            }

            $previousEdition = $this->previousEditionFor($edition);
            $hasil = [];

            foreach ($quantities as $organizationId => $quantity) {
                $newQuantity = max(0, (int) $quantity);
                $previousQuantity = $previousEdition
                    ? (int) (PublicationEditionOrder::where('publication_edition_id', $previousEdition->id)->where('organization_id', $organizationId)->value('quantity') ?? 0)
                    : 0;
                $existing = PublicationEditionOrder::where('publication_edition_id', $edition->id)
                    ->where('organization_id', $organizationId)->lockForUpdate()->first();
                $oldQuantity = $existing ? (int) $existing->quantity : $previousQuantity;
                $changeType = PublicationOrderChangeType::dari($previousQuantity, $newQuantity);

                $order = PublicationEditionOrder::updateOrCreate(
                    ['publication_edition_id' => $edition->id, 'organization_id' => $organizationId],
                    ['quantity' => $newQuantity, 'previous_quantity' => $previousQuantity, 'change_type' => $changeType],
                );
                $hasil[$organizationId] = $order;

                if ($oldQuantity === $newQuantity) {
                    continue;
                }

                PublicationOrderChange::create([
                    'publication_edition_order_id' => $order->id,
                    'publication_edition_id' => $edition->id,
                    'organization_id' => $organizationId,
                    'old_quantity' => $oldQuantity,
                    'new_quantity' => $newQuantity,
                    'quantity_delta' => $newQuantity - $oldQuantity,
                    'change_type' => $changeType,
                    'changed_by' => Auth::id() !== null ? (string) Auth::id() : null,
                    'source' => $source,
                    'reason' => $alasan !== null ? mb_substr($alasan, 0, 255) : null,
                ]);
            }

            return $hasil;
        });
    }

    private function previousEditionFor(PublicationEdition $edition): ?PublicationEdition
    {
        $edition->loadMissing('publication');

        return $edition->publication?->carry_forward_orders ? $this->previousEditionResolver->resolve($edition) : null;
    }
}
