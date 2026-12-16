<?php

namespace App\Filament\Resources\Peran\Pages;

use App\Filament\Resources\Peran\PeranResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPeran extends ListRecords
{
    protected static string $resource = PeranResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
