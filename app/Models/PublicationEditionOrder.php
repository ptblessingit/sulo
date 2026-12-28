<?php

namespace App\Models;

use App\Enums\PublicationOrderChangeType;
use App\Enums\PublicationPriceClass;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Pesanan satu Jemaat / C.K. / T.K. untuk satu edisi. Struktur sama dengan SIGET.
 * Kontak pemesan (data pribadi) ada di metadata['public_order'] seperti di SIGET.
 */
class PublicationEditionOrder extends Model
{
    use HasUuids;

    protected $fillable = ['publication_edition_id', 'organization_id', 'quantity', 'previous_quantity', 'change_type', 'price_class_snapshot', 'unit_price_snapshot', 'subtotal', 'verified_at', 'verified_by', 'metadata'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'previous_quantity' => 'integer',
            'change_type' => PublicationOrderChangeType::class,
            'price_class_snapshot' => PublicationPriceClass::class,
            'unit_price_snapshot' => 'integer',
            'subtotal' => 'integer',
            'verified_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(PublicationEdition::class, 'publication_edition_id');
    }

    public function organisasi(): BelongsTo
    {
        return $this->belongsTo(Organisasi::class, 'organization_id', 'uid');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(PublicationOrderChange::class);
    }

    public function telepon(): ?string
    {
        return $this->metadata['public_order']['contact_phone'] ?? null;
    }

    /** Sumber perubahan yang hanya memindahkan data lama (bukan tindakan pemesan atau petugas). */
    public const SUMBER_PEMULIHAN = ['PEMULIHAN_EXCEL', 'PEMULIHAN_SIGET'];

    /**
     * Pembaruan terakhir yang bermakna: perubahan terakhir oleh pemesan (tautan) atau petugas.
     * Pesanan yang hanya dipulihkan memakai waktu kirim formulir aslinya bila ada.
     *
     * @return array{waktu: ?CarbonInterface, oleh: ?string, lewat: string, alasan: ?string}
     */
    public function pembaruanTerakhir(): array
    {
        return $this->pembaruanTerakhirCache ??= $this->hitungPembaruanTerakhir();
    }

    protected ?array $pembaruanTerakhirCache = null;

    private function hitungPembaruanTerakhir(): array
    {
        $po = (array) ($this->metadata['public_order'] ?? []);
        $c = $this->relationLoaded('changes') ? $this->getRelation('changes')->sortByDesc('created_at')->first(fn ($c) => ! in_array($c->source, self::SUMBER_PEMULIHAN, true))
            : $this->changes()->whereNotIn('source', self::SUMBER_PEMULIHAN)->latest('created_at')->first();
        $petugas = fn (?string $id) => $id ? User::whereKey($id)->value('name') : null;

        if ($c) {
            return match ($c->source) {
                'PUBLIC_ORDER_FORM' => ['waktu' => $c->created_at, 'oleh' => $po['contact_name'] ?? null, 'lewat' => 'Tautan pesanan'.(($n = $petugas($c->changed_by)) ? ' · dicatat '.$n : ''), 'alasan' => null],
                'PERMINTAAN_CUSTOMER' => ['waktu' => $c->created_at, 'oleh' => $petugas($c->changed_by), 'lewat' => 'Permintaan customer', 'alasan' => $c->reason],
                default => ['waktu' => $c->created_at, 'oleh' => $petugas($c->changed_by), 'lewat' => 'Input petugas', 'alasan' => $c->reason],
            };
        }
        if (filled($po['submitted_at'] ?? null)) {
            return ['waktu' => Carbon::parse($po['submitted_at']), 'oleh' => $po['contact_name'] ?? null, 'lewat' => 'Tautan pesanan (data lama)', 'alasan' => null];
        }
        $c = $this->relationLoaded('changes') ? $this->getRelation('changes')->sortByDesc('created_at')->first() : $this->changes()->latest('created_at')->first();

        return ['waktu' => $c?->created_at ?? $this->updated_at, 'oleh' => null,
            'lewat' => match ($c?->source) {
                'PEMULIHAN_EXCEL' => 'Impor Excel', 'PEMULIHAN_SIGET' => 'Pemulihan SIGET lama', default => 'Petugas'
            }, 'alasan' => null];
    }
}
