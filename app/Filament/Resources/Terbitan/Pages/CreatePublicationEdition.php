<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Filament\Resources\Terbitan\PublicationEditionResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePublicationEdition extends CreateRecord
{
    protected static string $resource = PublicationEditionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'status' => 'DRAFT', 'metadata' => []];
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Edisi berhasil ditambahkan sebagai Draft. Tetapkan harga, lalu buka pemesanan.';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
