<?php

namespace Tests\Feature;

use App\Models\BahanBaku;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SeederProduksiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        putenv('ADMIN_PASSWORD');
        unset($_ENV['ADMIN_PASSWORD'], $_SERVER['ADMIN_PASSWORD']);
        parent::tearDown();
    }

    private function kataSandi(?string $nilai): void
    {
        $nilai === null ? putenv('ADMIN_PASSWORD') : putenv("ADMIN_PASSWORD={$nilai}");
        $_ENV['ADMIN_PASSWORD'] = $_SERVER['ADMIN_PASSWORD'] = $nilai;
    }

    public function test_produksi_menolak_kata_sandi_bawaan(): void
    {
        $this->app['env'] = 'production';
        $this->kataSandi('ganti-password-ini');

        $this->expectException(RuntimeException::class);
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();
    }

    public function test_produksi_tanpa_data_contoh(): void
    {
        $this->app['env'] = 'production';
        $this->kataSandi('kata-sandi-yang-kuat-123');

        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();

        $this->assertSame(0, BahanBaku::count());
        $this->assertTrue(User::first()->punyaPeran('admin'));
    }

    public function test_lokal_tetap_dengan_data_contoh(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThan(0, BahanBaku::count());
    }
}
