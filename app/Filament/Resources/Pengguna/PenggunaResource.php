<?php

namespace App\Filament\Resources\Pengguna;

use App\Filament\Concerns\DijagaIzin;
use App\Filament\Resources\Pengguna\Pages\CreatePengguna;
use App\Filament\Resources\Pengguna\Pages\EditPengguna;
use App\Filament\Resources\Pengguna\Pages\ListPengguna;
use App\Models\Peran;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class PenggunaResource extends Resource
{
    use DijagaIzin;

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $modelLabel = 'pengguna';

    protected static ?string $pluralModelLabel = 'pengguna';

    protected static ?string $navigationLabel = 'Pengguna';

    protected static string|UnitEnum|null $navigationGroup = 'Administrasi';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'pengguna';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(255),
            TextInput::make('email')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
            TextInput::make('password')->label('Kata sandi')->password()->revealable()
                ->minLength(8)
                ->required(fn ($livewire) => $livewire instanceof CreateRecord)
                ->dehydrated(fn (?string $state) => filled($state))
                ->helperText(fn ($livewire) => $livewire instanceof CreateRecord ? null : 'Kosongkan bila tidak diubah.'),
            CheckboxList::make('peran')->label('Peran')
                ->relationship('peran', 'nama')
                ->descriptions(fn () => Peran::pluck('keterangan', 'id')->all())
                ->columns(2)->columnSpanFull()
                ->required()
                // Peran Admin hanya bisa diberikan oleh Admin.
                ->disableOptionWhen(fn (string $value) => (int) $value === static::idAdmin() && ! auth()->user()?->punyaPeran('admin'))
                // Pengguna tidak mengubah perannya sendiri, supaya tidak mengunci diri.
                ->disabled(fn (?Model $record) => $record?->is(auth()->user()))
                ->helperText(fn (?Model $record) => $record?->is(auth()->user()) ? 'Peran Anda sendiri hanya bisa diubah oleh admin lain.' : null)
                ->rule(fn (?Model $record) => function (string $attribute, $value, Closure $fail) use ($record) {
                    $tetapAdmin = in_array(static::idAdmin(), array_map('intval', (array) $value), true);
                    if ($record instanceof User && $record->punyaPeran('admin') && ! $tetapAdmin && static::jumlahAdmin() <= 1) {
                        $fail('Ini satu-satunya Admin SULO. Berikan peran Admin ke pengguna lain dulu.');
                    }
                }),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('peran.nama')->label('Peran')->badge(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPengguna::route('/'),
            'create' => CreatePengguna::route('/create'),
            'edit' => EditPengguna::route('/{record}/edit'),
        ];
    }

    /** Akun Admin hanya boleh diubah oleh Admin. */
    public static function canEdit(Model $record): bool
    {
        return static::bolehIzin('pengguna.kelola')
            && (! $record->punyaPeran('admin') || auth()->user()?->punyaPeran('admin'));
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record)
            && ! $record->is(auth()->user())
            && ! ($record->punyaPeran('admin') && static::jumlahAdmin() <= 1);
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function idAdmin(): ?int
    {
        return Peran::where('kode', 'admin')->value('id');
    }

    public static function jumlahAdmin(): int
    {
        return User::whereHas('peran', fn ($q) => $q->where('kode', 'admin'))->count();
    }

    protected static function izinLihat(): string
    {
        return 'pengguna.kelola';
    }

    protected static function izinKelola(): string
    {
        return 'pengguna.kelola';
    }
}
