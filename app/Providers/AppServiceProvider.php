<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 1. Detectar automáticamente el host dinámico (sea el de Cloudflare o cualquiera)
        $host = request()->header('X-Forwarded-Host') ?? request()->header('Host');

        if ($host) {
            // Forzar a Laravel y Livewire a usar la URL del Host que hace la petición
            URL::forceRootUrl(request()->schemeAndHttpHost());
        }

        // 2. Si la conexión pasa por un proxy HTTPS (como Cloudflare Tunnel), forzar esquema seguro
        if (request()->header('X-Forwarded-Proto') === 'https' || request()->secure()) {
            URL::forceScheme('https');
        }

        // 3. Los listeners de dominio viven en app/Listeners y se registran por
        // descubrimiento automático de Laravel 13 (type-hint del evento en
        // handle()). NO registrarlos aquí con Event::listen(): se duplicarían.
    }
}
