<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

/** Tautan formulir pesanan publik di dasbor, dengan tombol salin dan bagikan ke WhatsApp. */
class TautanPesananWidget extends Widget
{
    protected string $view = 'filament.widgets.tautan-pesanan';

    protected static ?int $sort = -2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('terbitan.lihat');
    }
}
