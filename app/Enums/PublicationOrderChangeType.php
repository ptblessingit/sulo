<?php

namespace App\Enums;

/** Perubahan pesanan dibanding edisi sebelumnya. Nilai sama dengan SIGET. */
enum PublicationOrderChangeType: string
{
    case Unchanged = 'UNCHANGED';
    case Increased = 'INCREASED';
    case Decreased = 'DECREASED';
    case NewOrder = 'NEW_ORDER';
    case Stopped = 'STOPPED';

    public function label(): string
    {
        return match ($this) {
            self::Unchanged => 'Tetap',
            self::Increased => 'Bertambah',
            self::Decreased => 'Berkurang',
            self::NewOrder => 'Pesanan baru',
            self::Stopped => 'Berhenti',
        };
    }

    /** Sama dengan aturan SIGET (BulkOrderEntryService::resolveChangeType). */
    public static function dari(int $sebelumnya, int $sekarang): self
    {
        return match (true) {
            $sebelumnya === 0 && $sekarang > 0 => self::NewOrder,
            $sekarang > $sebelumnya => self::Increased,
            $sekarang < $sebelumnya => self::Decreased,
            default => self::Unchanged,
        };
    }
}
