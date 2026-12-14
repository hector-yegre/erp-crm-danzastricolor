<?php

namespace App\Filament\Admin\Widgets;

use App\Models\AcademicLevel;
use App\Models\CourseClass;
use App\Models\Student;
use App\Models\Teacher;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Tarjetas de conteo general del dashboard /admin: estudiantes, profesores,
 * clases y niveles académicos activos.
 */
class EstadisticasGeneralesWidget extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        return [
            Stat::make('Estudiantes activos', Student::query()->where('status', 'active')->count())
                ->icon('heroicon-o-user-group')
                ->color('primary')
                ->description('Con estatus activo'),

            Stat::make('Profesores activos', Teacher::query()->where('is_active', true)->count())
                ->icon('heroicon-o-academic-cap')
                ->color('sky')
                ->description('Contratación activa'),

            Stat::make('Clases activas', CourseClass::query()->where('is_active', true)->count())
                ->icon('heroicon-o-rectangle-stack')
                ->color('emerald')
                ->description('Vigentes'),

            Stat::make('Niveles académicos', AcademicLevel::query()->where('is_active', true)->count())
                ->icon('heroicon-o-queue-list')
                ->color('amber')
                ->description('Activos'),
        ];
    }
}
