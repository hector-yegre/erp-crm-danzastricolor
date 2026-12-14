<?php

use App\Filament\Pages\Auth\SetPassword;
use App\Http\Controllers\AcademicRecordController;
use App\Http\Controllers\ReporteController;
use App\Http\Middleware\EnsurePortalRole;
use App\Http\Middleware\RestrictPanelAccess;
use Illuminate\Support\Facades\Route;

// Unificamos el GET y POST en el componente de Filament
// Firma RELATIVA: valida path+query sin importar host/puerto/esquema,
// evita 403 "Invalid signature" al abrir el enlace desde otro dominio o puerto
Route::get('/set-password/{user}', SetPassword::class)
    ->name('password.set')
    ->middleware('signed:relative');

// Reportes PDF del dashboard de cobranza (panel admin).
Route::middleware(['web', 'auth', RestrictPanelAccess::class])
    ->prefix('admin/reportes')
    ->name('admin.reportes.')
    ->group(function (): void {
        Route::get('/mensualidades', [ReporteController::class, 'mensualidades'])
            ->name('mensualidades');

        Route::get('/docente', [ReporteController::class, 'docente'])
            ->name('docente');
    });

// Récord Académico PDF en el panel administrativo.
Route::middleware(['web', 'auth', RestrictPanelAccess::class])
    ->get('/admin/estudiantes/{student}/record-academico', [AcademicRecordController::class, 'adminDownload'])
    ->name('admin.students.academic-record');

// Récord Académico PDF en el portal familiar (valida ownsStudent en servidor).
Route::middleware(['web', 'auth', EnsurePortalRole::class])
    ->get('/portal/estudiantes/{student}/record-academico', [AcademicRecordController::class, 'portalDownload'])
    ->name('portal.students.academic-record');
