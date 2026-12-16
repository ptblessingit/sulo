<?php

namespace App\Domain\Publication\Services;

use App\Domain\Publication\Exceptions\PublicationEditionTransitionException;
use App\Enums\PublicationEditionStatus as Status;
use App\Enums\PublicationPriceClass;
use App\Models\PublicationEdition;
use App\Models\PublicationEditionPrice;
use Illuminate\Support\Facades\DB;

/**
 * Harga dan status pemesanan edisi.
 *
 * Di SIGET status edisi tidak bisa diubah dari layar (hanya Draft saat dibuat),
 * padahal formulir pesanan publik hanya menerima edisi "Dibuka untuk pemesanan".
 * SULO menambahkan perpindahan status fase pemesanan berikut. Status distribusi
 * (persiapan, pengiriman, selesai) akan diatur oleh modul distribusi di tahap 4.
 */
class PublicationEditionService
{
    /** @var array<string, list<Status>> aksi => status asal yang diizinkan */
    public const PERPINDAHAN = [
        'buka' => [Status::Draft, Status::OrderClosed],
        'tutup' => [Status::OpenForOrder],
        'batal' => [Status::Draft, Status::OpenForOrder, Status::OrderClosed],
    ];

    public function bolehPindah(PublicationEdition $edition, string $aksi): bool
    {
        return in_array($edition->status, self::PERPINDAHAN[$aksi] ?? [], true);
    }

    /** @throws PublicationEditionTransitionException */
    public function bukaPemesanan(PublicationEdition $edition): void
    {
        $this->pastikan($edition, 'buka', 'dibuka untuk pemesanan');
        if (! $edition->hargaLengkap()) {
            throw new PublicationEditionTransitionException('Tetapkan harga Kelas Kota dan Kelas Desa sebelum membuka pemesanan.');
        }
        $edition->update(['status' => Status::OpenForOrder]);
    }

    /** @throws PublicationEditionTransitionException */
    public function tutupPemesanan(PublicationEdition $edition): void
    {
        $this->pastikan($edition, 'tutup', 'ditutup');
        $edition->update(['status' => Status::OrderClosed]);
    }

    /** @throws PublicationEditionTransitionException */
    public function batalkan(PublicationEdition $edition): void
    {
        $this->pastikan($edition, 'batal', 'dibatalkan');
        $edition->update(['status' => Status::Cancelled]);
    }

    /**
     * Dari SIGET: harga kosong berarti harga kelas itu dihapus.
     *
     * @param  array<string, int|string|null>  $harga  kode kelas => harga
     */
    public function simpanHarga(PublicationEdition $edition, array $harga): void
    {
        DB::transaction(function () use ($edition, $harga) {
            foreach (PublicationPriceClass::cases() as $kelas) {
                $nilai = $harga[$kelas->value] ?? null;
                $q = PublicationEditionPrice::where('publication_edition_id', $edition->id)->where('price_class', $kelas->value);
                if ($nilai === null || $nilai === '') {
                    $q->delete();

                    continue;
                }
                PublicationEditionPrice::updateOrCreate(
                    ['publication_edition_id' => $edition->id, 'price_class' => $kelas->value],
                    ['unit_price' => (int) $nilai],
                );
            }
        });
        $edition->unsetRelation('prices');
    }

    private function pastikan(PublicationEdition $edition, string $aksi, string $kata): void
    {
        if (! $this->bolehPindah($edition, $aksi)) {
            throw new PublicationEditionTransitionException("Edisi berstatus \"{$edition->status->label()}\" tidak dapat {$kata}.");
        }
    }
}
