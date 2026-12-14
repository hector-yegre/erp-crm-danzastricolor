<?php

namespace App\Filament\Teachers\Pages;

use App\Filament\Teachers\Widgets\TeacherAcademicHistoryWidget;
use App\Filament\Teachers\Widgets\TeacherClassHistoryWidget;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;

class TeacherFormacion extends BaseDashboard
{
    protected static string $routePath = 'formacion';
    protected static ?string $title = 'Mi Formación Académica';
    protected static ?string $navigationLabel = 'Formación Académica';
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    public function getHeaderWidgets(): array
    {
        return [
            TeacherAcademicHistoryWidget::class,
            TeacherClassHistoryWidget::class,
        ];
    }
}