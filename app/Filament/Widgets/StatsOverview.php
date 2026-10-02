<?php

namespace App\Filament\Widgets;

use App\Models\AcademicLevel;
use App\Models\CourseClass;
use App\Models\Student;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends BaseWidget
{
    // Sin la palabra 'static'
    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $activeStudents = Student::where('status', 'active')->count();
        $totalStudents = Student::count();
        $activeClasses = CourseClass::where('is_active', true)->count();
        $activeLevels = AcademicLevel::where('is_active', true)->count();

        return [
            Stat::make('Estudiantes Activos', $activeStudents)
                ->description("De {$totalStudents} registrados")
                ->descriptionIcon('heroicon-m-user-group')
                ->color('success'),

            Stat::make('Clases Activas', $activeClasses)
                ->description('Secciones y talleres en curso')
                ->descriptionIcon('heroicon-m-academic-cap')
                ->color('primary'),

            Stat::make('Niveles Académicos', $activeLevels)
                ->description('Estructura vigente')
                ->descriptionIcon('heroicon-m-chart-bar')
                ->color('warning'),
        ];
    }
}