<?php

namespace App\Filament\Resources\Terbitan\Pages;

use App\Domain\Publication\Exceptions\PublicationCycleChangeNotAllowedException;
use App\Domain\Publication\Services\PublicationCycleGuardService;
use App\Filament\Resources\Terbitan\PublicationResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditPublication extends EditRecord
{
    protected static string $resource = PublicationResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        try {
            app(PublicationCycleGuardService::class)->validate($this->record, $data['cycle_type'], (int) $data['editions_per_year']);
        } catch (PublicationCycleChangeNotAllowedException $e) {
            throw ValidationException::withMessages(['data.editions_per_year' => $e->getMessage()]);
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
