<?php

namespace App\Filament\Teachers\Pages;

use App\Filament\Teachers\Widgets\MyClassesWidget;
use App\Filament\Teachers\Widgets\MyStudentsWidget;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;

class TeacherDashboard extends BaseDashboard
{
    protected static ?string $title = 'Inicio del Docente';
    protected static ?string $navigationLabel = 'Inicio';
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    public function getHeaderWidgets(): array
    {
        return [
            MyClassesWidget::class,
            MyStudentsWidget::class,
        ];
    }
}