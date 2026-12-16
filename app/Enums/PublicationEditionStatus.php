<?php

namespace App\Enums;

/** Status edisi terbitan. Nilai sama dengan SIGET. */
enum PublicationEditionStatus: string
{
    case Draft = 'DRAFT';
    case OpenForOrder = 'OPEN_FOR_ORDER';
    case OrderClosed = 'ORDER_CLOSED';
    case PreparingDistribution = 'PREPARING_DISTRIBUTION';
    case Shipping = 'SHIPPING';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::OpenForOrder => 'Dibuka untuk pemesanan',
            self::OrderClosed => 'Pemesanan ditutup',
            self::PreparingDistribution => 'Persiapan distribusi',
            self::Shipping => 'Dalam pengiriman',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function warna(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::OpenForOrder => 'success',
            self::OrderClosed => 'warning',
            self::PreparingDistribution, self::Shipping => 'info',
            self::Completed => 'primary',
            self::Cancelled => 'danger',
        };
    }

    /** @return array<string, string> */
    public static function pilihan(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
