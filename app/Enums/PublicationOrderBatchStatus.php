<?php

namespace App\Enums;

/** Status pesanan satu klasis untuk satu edisi. Nilai sama dengan SIGET. */
enum PublicationOrderBatchStatus: string
{
    case Draft = 'DRAFT';
    case Verified = 'VERIFIED';
    case Locked = 'LOCKED';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Verified => 'Terverifikasi',
            self::Locked => 'Dikunci',
        };
    }
}
