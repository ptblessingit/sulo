<?php

namespace App\Filament\Resources\Peran\Pages;

use App\Filament\Resources\Peran\PeranResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPeran extends EditRecord
{
    protected static string $resource = PeranResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        if (! PeranResource::bolehUbah()) {
            $this->form->disabled();
        }
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return PeranResource::pecahIzin($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        abort_unless(PeranResource::bolehUbah(), 403);

        if ($this->record->kode === 'admin') {
            $data['semua_izin'] = true;
        }

        return PeranResource::gabungkanIzin($data);
    }

    protected function getFormActions(): array
    {
        return PeranResource::bolehUbah() ? parent::getFormActions() : [$this->getCancelFormAction()->label('Kembali')];
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
