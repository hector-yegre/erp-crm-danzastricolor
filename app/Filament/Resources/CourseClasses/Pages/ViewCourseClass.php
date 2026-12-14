<?php

namespace App\Filament\Resources\CourseClasses\Pages;

use App\Filament\Resources\CourseClasses\CourseClassResource;
use Filament\Resources\Pages\ViewRecord;

class ViewCourseClass extends ViewRecord
{
    protected static string $resource = CourseClassResource::class;

    // Se vacían las acciones para ocultar el botón "Editar" de la clase
    protected function getHeaderActions(): array
    {
        return [];
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Información de la Clase';
    }

    public function getContentTabIcon(): ?string
    {
        return 'heroicon-o-information-circle';
    }
}