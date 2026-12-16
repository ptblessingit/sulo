<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function peran(): BelongsToMany
    {
        return $this->belongsToMany(Peran::class, 'peran_pengguna', 'user_id', 'peran_id')->withTimestamps();
    }

    public function punyaPeran(string $kode): bool
    {
        return $this->peran->contains('kode', $kode);
    }

    public function punyaIzin(string $izin): bool
    {
        return $this->peran->contains(fn (Peran $p) => $p->punyaIzin($izin));
    }

    /** Hanya akun yang sudah diberi minimal satu peran yang bisa masuk. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->peran()->exists();
    }
}
