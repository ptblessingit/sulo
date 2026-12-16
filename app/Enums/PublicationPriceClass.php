<?php

namespace App\Enums;

/** Kelas harga jemaat. Nilai sama dengan SIGET. */
enum PublicationPriceClass: string
{
    case City = 'CITY';
    case Village = 'VILLAGE';

    public function label(): string
    {
        return match ($this) {
            self::City => 'Kelas Kota',
            self::Village => 'Kelas Desa',
        };
    }

    /** @return array<string, string> */
    public static function pilihan(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
