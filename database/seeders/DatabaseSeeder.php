<?php

namespace Database\Seeders;

use App\Models\Peran;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Peran::pasangBawaan();

        // Di produksi: tanpa data contoh, dan admin awal hanya dengan kata sandi yang sengaja diisi.
        $produksi = app()->isProduction();
        if ($produksi && (blank(env('ADMIN_PASSWORD')) || env('ADMIN_PASSWORD') === 'ganti-password-ini' || strlen((string) env('ADMIN_PASSWORD')) < 12)) {
            throw new \RuntimeException('Di produksi, isi ADMIN_EMAIL dan ADMIN_PASSWORD (minimal 12 karakter, bukan bawaan) di .env sebelum db:seed, lalu hapus ADMIN_PASSWORD setelah masuk.');
        }

        $admin = User::firstOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@sulo.test')],
            ['name' => 'Admin SULO', 'password' => Hash::make(env('ADMIN_PASSWORD', 'ganti-password-ini'))],
        );
        $admin->peran()->syncWithoutDetaching(Peran::where('kode', 'admin')->pluck('id'));

        if (! $produksi) {
            $this->call(ContohDataSeeder::class);
        }
    }
}
