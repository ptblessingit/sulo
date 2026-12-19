<?php

namespace App\Filament\Resources\Terbitan\RelationManagers;

use App\Domain\Publication\Services\ImporPesananService;
use App\Enums\ImporPesananStatus;
use App\Filament\Resources\Terbitan\ImporPesananResource;
use App\Models\ImporPesananBaris;
use App\Models\Organisasi;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use RuntimeException;

class BarisImporRelationManager extends RelationManager
{
    protected static string $relationship = 'baris';

    protected static ?string $title = 'Baris pesanan';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('no_baris')
            ->columns([
                TextColumn::make('no_baris')->label('No')->sortable(),
                TextColumn::make('unit')->label('Jemaat / tempat pelayanan')->searchable(['unit', 'klasis', 'wilayah'])
                    ->description(fn (ImporPesananBaris $r) => collect([$r->jenis, $r->klasis, $r->wilayah])->filter()->implode(' · ')),
                TextColumn::make('kode_edisi')->label('Edisi')->badge(),
                TextColumn::make('jumlah')->alignEnd(),
                TextColumn::make('telepon')->label('No. HP')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (ImporPesananStatus $state) => $state->label())
                    ->color(fn (ImporPesananStatus $state) => $state->warna()),
                TextColumn::make('organisasi.nama')->label('Dicocokkan ke')->placeholder('–')
                    ->description(fn (ImporPesananBaris $r) => $r->catatan)->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')->options(ImporPesananStatus::pilihan()),
                SelectFilter::make('kode_edisi')->label('Edisi')
                    ->options(fn () => $this->getOwnerRecord()->baris()->distinct()->pluck('kode_edisi', 'kode_edisi')->filter()->all()),
                SelectFilter::make('wilayah')
                    ->options(fn () => $this->getOwnerRecord()->baris()->distinct()->orderBy('wilayah')->pluck('wilayah', 'wilayah')->filter()->all()),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('pilih')->label('Pilih jemaat')->icon(Heroicon::OutlinedMagnifyingGlass)
                        ->visible(fn (ImporPesananBaris $r) => $r->status !== ImporPesananStatus::Tersimpan)
                        ->authorize(fn () => ImporPesananResource::bolehKelola())
                        ->fillForm(fn (ImporPesananBaris $r) => ['organization_id' => $r->organization_id])
                        ->schema([
                            Select::make('organization_id')->label('Jemaat / C.K. / T.K.')->required()->searchable()
                                ->getSearchResultsUsing(fn (string $search) => Organisasi::with('induk.induk')->whereIn('jenis', Organisasi::JENIS_PEMESAN)
                                    ->where(fn ($q) => $q->where('nama', 'like', "%{$search}%")->orWhere('kode', 'like', "%{$search}%"))
                                    ->limit(30)->get()->mapWithKeys(fn (Organisasi $o) => [$o->uid => $o->nama.' — '.($o->klasis()?->nama ?? 'tanpa klasis')]))
                                ->getOptionLabelUsing(fn ($value) => Organisasi::where('uid', $value)->value('nama')),
                        ])
                        ->action(fn (ImporPesananBaris $r, array $data) => $this->jalankan(fn () => app(ImporPesananService::class)->pilihManual($r, $data['organization_id']), 'Jemaat dipilih')),
                    Action::make('lewati')->label('Lewati baris')->icon(Heroicon::OutlinedForward)->color('gray')
                        ->visible(fn (ImporPesananBaris $r) => ! in_array($r->status, [ImporPesananStatus::Tersimpan, ImporPesananStatus::Dilewati], true))
                        ->authorize(fn () => ImporPesananResource::bolehKelola())
                        ->action(fn (ImporPesananBaris $r) => $this->jalankan(fn () => app(ImporPesananService::class)->lewati($r), 'Baris dilewati')),
                    Action::make('kembalikan')->label('Cocokkan otomatis lagi')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                        ->visible(fn (ImporPesananBaris $r) => in_array($r->status, [ImporPesananStatus::Manual, ImporPesananStatus::Dilewati], true))
                        ->authorize(fn () => ImporPesananResource::bolehKelola())
                        ->action(fn (ImporPesananBaris $r) => $this->jalankan(fn () => app(ImporPesananService::class)->kembalikan($r), 'Baris dikembalikan; klik "Cocokkan ulang".')),
                ]),
            ]);
    }

    private function jalankan(callable $aksi, string $judul): void
    {
        try {
            $aksi();
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }
        Notification::make()->success()->title($judul)->send();
    }
}
