<?php
// En App\Filament\Resources\CourseClasses\Pages\CreateCourseClass.php

// En App\Filament\Resources\CourseClasses\Pages\CreateCourseClass.php

namespace App\Filament\Resources\CourseClasses\Pages;

use App\Filament\Resources\CourseClasses\CourseClassResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCourseClass extends CreateRecord
{
    protected static string $resource = CourseClassResource::class;

    protected function getFormActions(): array
    {
        // Oculta los botones por defecto del pie de página
        return [];
    }

    /**
     * Limpia el costo adicional si la clase quedó sin "has_extra_cost":
     * los campos ocultos del wizard no se dehydratan, así que se normaliza aquí.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (($data['has_extra_cost'] ?? false) !== true) {
            $data['extra_cost_amount'] = null;
            $data['extra_cost_label'] = null;
        }

        return $data;
    }

    // Sobrescribe el Wizard para inyectarle el submitAction solo en esta página
    public function getSteps(): array
    {
        // Si tu CreateRecord define los pasos dinámicamente
        return parent::getSteps();
    }
}