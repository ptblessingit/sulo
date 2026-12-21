<?php

namespace App\Models;

use App\Enums\PublicationPriceClass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat perubahan dan kunci kelas harga satu Jemaat / C.K. / T.K. */
class PublicationPriceClassLog extends Model
{
    public const UPDATED_AT = null;

    public const TETAPKAN = 'TETAPKAN';

    public const KOSONGKAN = 'KOSONGKAN';

    public const KUNCI = 'KUNCI';

    public const BUKA = 'BUKA';

    protected $fillable = ['organization_id', 'action', 'from_class', 'to_class', 'reason', 'user_id'];

    protected function casts(): array
    {
        return ['from_class' => PublicationPriceClass::class, 'to_class' => PublicationPriceClass::class];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function keterangan(): string
    {
        $pendek = fn (?PublicationPriceClass $k) => match ($k) {
            PublicationPriceClass::City => 'Kota', PublicationPriceClass::Village => 'Desa', default => 'kosong',
        };
        $dari = $pendek($this->from_class);
        $ke = $pendek($this->to_class);

        return match ($this->action) {
            self::TETAPKAN => "{$dari} → {$ke}",
            self::KOSONGKAN => "{$dari} dikosongkan",
            self::KUNCI => "Dikunci ({$ke})",
            self::BUKA => 'Kunci dibuka',
            default => $this->action,
        };
    }
}
