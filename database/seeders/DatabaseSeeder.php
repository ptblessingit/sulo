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

        $admin = User::firstOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@sulo.test')],
            ['name' => 'Admin SULO', 'password' => Hash::make(env('ADMIN_PASSWORD', 'ganti-password-ini'))],
        );
        $admin->peran()->syncWithoutDetaching(Peran::where('kode', 'admin')->pluck('id'));

        $this->call(ContohDataSeeder::class);
    }
}
