<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Menjaga resource Filament dengan izin SULO.
 *
 * Resource yang memakai trait ini mengisi `izinLihat()` dan `izinKelola()`.
 * Melihat daftar butuh izin lihat; membuat, mengubah, dan menghapus butuh izin kelola.
 */
trait DijagaIzin
{
    abstract protected static function izinLihat(): string;

    abstract protected static function izinKelola(): string;

    protected static function bolehIzin(string $izin): bool
    {
        return (bool) auth()->user()?->can($izin);
    }

    public static function canViewAny(): bool
    {
        return static::bolehIzin(static::izinLihat());
    }

    public static function canView(Model $record): bool
    {
        return static::bolehIzin(static::izinLihat());
    }

    public static function canCreate(): bool
    {
        return static::bolehIzin(static::izinKelola());
    }

    public static function canEdit(Model $record): bool
    {
        return static::bolehIzin(static::izinKelola());
    }

    public static function canDelete(Model $record): bool
    {
        return static::bolehIzin(static::izinKelola());
    }

    public static function canDeleteAny(): bool
    {
        return static::bolehIzin(static::izinKelola());
    }
}
