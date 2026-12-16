<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Filament\Resources\Terbitan\PublicationEditionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPublicationEditions extends ListRecords
{
    protected static string $resource = PublicationEditionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
