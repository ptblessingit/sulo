<?php

namespace App\Providers;

use App\Models\Pengaturan;
use App\Services\HppCalculator;
use App\Support\Izin;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(HppCalculator::class, fn () => new HppCalculator(Pengaturan::aktif()));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Izin dari katalog diputuskan oleh peran pengguna; kemampuan lain
        // (mis. policy model) tetap berjalan seperti biasa.
        Gate::before(function ($user, string $ability) {
            if (Izin::dikenal($ability)) {
                return $user->punyaIzin($ability);
            }

            return null;
        });
    }
}
