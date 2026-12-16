<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Filament\Resources\Terbitan\PublicationEditionResource;
use Filament\Resources\Pages\EditRecord;

class EditPublicationEdition extends EditRecord
{
    protected static string $resource = PublicationEditionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PublicationEditionResource::aksiHarga()->after(fn () => $this->refreshFormData([])),
            PublicationEditionResource::aksiBuka(),
            PublicationEditionResource::aksiTutup(),
            PublicationEditionResource::aksiBatal(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
