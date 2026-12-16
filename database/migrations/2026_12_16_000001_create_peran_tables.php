<?php

use App\Support\Izin;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('peran', function (Blueprint $table) {
            $table->id();
            $table->string('kode')->unique();
            $table->string('nama');
            $table->text('keterangan')->nullable();
            $table->boolean('semua_izin')->default(false);
            $table->json('izin')->nullable();
            $table->timestamps();
        });

        Schema::create('peran_pengguna', function (Blueprint $table) {
            $table->foreignId('peran_id')->constrained('peran')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['peran_id', 'user_id']);
        });

        // Peran bawaan ditulis langsung (bukan lewat model) agar migrasi ini tetap
        // berjalan sama walaupun model berubah kelak.
        $now = now();
        foreach (Izin::peranBawaan() as $kode => $p) {
            DB::table('peran')->insert([
                'kode' => $kode, 'nama' => $p['nama'], 'keterangan' => $p['keterangan'],
                'semua_izin' => $p['semua_izin'], 'izin' => json_encode($p['izin']),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Sebelum ada peran, semua akun bisa memakai semua fitur. Supaya tidak ada
        // yang tiba-tiba terkunci setelah pembaruan, akun lama dijadikan Admin;
        // admin lalu menyesuaikan peran masing-masing dari menu Pengguna.
        $adminId = DB::table('peran')->where('kode', 'admin')->value('id');
        foreach (DB::table('users')->pluck('id') as $userId) {
            DB::table('peran_pengguna')->insert(['peran_id' => $adminId, 'user_id' => $userId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('peran_pengguna');
        Schema::dropIfExists('peran');
    }
};
