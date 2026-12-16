<?php

namespace App\Filament\Resources\Peran\Pages;

use App\Filament\Resources\Peran\PeranResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePeran extends CreateRecord
{
    protected static string $resource = PeranResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return PeranResource::gabungkanIzin($data);
    }
}
