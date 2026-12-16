<?php

namespace App\Models;

use App\Support\Izin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Peran extends Model
{
    protected $table = 'peran';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['izin' => 'array', 'semua_izin' => 'boolean'];
    }

    public function pengguna(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'peran_pengguna', 'peran_id', 'user_id')->withTimestamps();
    }

    public function punyaIzin(string $izin): bool
    {
        return $this->semua_izin || in_array($izin, $this->izin ?? [], true);
    }

    /**
     * Membuat peran bawaan yang belum ada. Peran yang sudah ada tidak diubah,
     * supaya penyesuaian admin tidak tertimpa saat perintah ini dijalankan ulang.
     *
     * @return list<string> kode peran yang baru dibuat
     */
    public static function pasangBawaan(): array
    {
        $dibuat = [];
        foreach (Izin::peranBawaan() as $kode => $data) {
            $peran = static::firstOrCreate(['kode' => $kode], $data);
            if ($peran->wasRecentlyCreated) {
                $dibuat[] = $kode;
            }
        }

        return $dibuat;
    }
}
