<?php

namespace App\Enums;

/** Siklus terbitan. Nilai sama dengan SIGET supaya data bisa dipindah apa adanya. */
enum PublicationCycleType: string
{
    case Periodic = 'PERIODIC';
    case Annual = 'ANNUAL';

    public function label(): string
    {
        return match ($this) {
            self::Periodic => 'Berkala',
            self::Annual => 'Tahunan',
        };
    }

    /** @return array<string, string> */
    public static function pilihan(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
