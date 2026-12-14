<?php

namespace App\Providers\Filament;

use App\Filament\Teachers\Pages\TeacherDashboard;
use App\Filament\Teachers\Pages\TeacherFormacion;
use App\Http\Middleware\EnsureTeacherRole;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Panel del docente (/tbprofesor): clases, estudiantes y formación académica.
 */
class TeacherPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('tbprofesor')
            ->path('tbprofesor')
            ->login()
            ->brandLogo(fn (): string => \App\Models\Settings::logoUrl())
            ->brandLogoHeight('2rem')
            ->brandName(fn (): string => \App\Models\Settings::schoolName('Danzas Tricolor').' · Docentes')
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): string => Blade::render('
                    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
                    <meta name="theme-color" content="#0891b2">
                    <meta name="apple-mobile-web-app-capable" content="yes">
                    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
                    <meta name="apple-mobile-web-app-title" content="Panel Docente">

                    <style>
                        body {
                            padding-top: env(safe-area-inset-top);
                            padding-bottom: env(safe-area-inset-bottom);
                            padding-left: env(safe-area-inset-left);
                            padding-right: env(safe-area-inset-right);
                        }
                        .fi-topbar {
                            padding-top: env(safe-area-inset-top);
                        }
                    </style>
                ')
            )
            ->colors([
                'primary' => Color::Cyan,
            ])
            ->databaseNotifications()
            ->pages([
                TeacherDashboard::class,
                TeacherFormacion::class,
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
                EnsureTeacherRole::class,
            ]);
    }
}