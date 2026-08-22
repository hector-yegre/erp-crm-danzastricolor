<?php

namespace App\Providers\Filament;

use App\Filament\Portal\Pages\PortalDashboard;
use App\Http\Middleware\EnsurePortalRole;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Portal familiar (/portal) para roles student y representative.
 * Aislamiento por construcción: solo se registran explícitamente sus páginas
 * y widgets; nada del panel admin es alcanzable desde aquí.
 */
class PortalPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('portal')
            ->path('portal')
            ->login()
            ->brandLogo('/images/logos_escuela/tricolor_fondo_blanco.jpeg')
            ->brandLogoHeight('6rem')
            ->brandName('Danzas Tricolor · Familias')
            ->colors([
                'primary' => Color::Amber,
            ])
            ->databaseNotifications()
            ->pages([
                PortalDashboard::class,
            ])
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsurePortalRole::class,
            ]);
    }
}
