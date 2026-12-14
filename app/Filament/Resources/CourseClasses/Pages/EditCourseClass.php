<?php

namespace App\Filament\Resources\CourseClasses\Pages;

use App\Filament\Resources\CourseClasses\CourseClassResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditCourseClass extends EditRecord
{
    protected static string $resource = CourseClassResource::class;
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

    /**
     * Limpia el costo adicional si la clase quedó sin "has_extra_cost":
     * los campos ocultos del wizard no se dehydratan, así que se normaliza aquí.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (($data['has_extra_cost'] ?? false) !== true) {
            $data['extra_cost_amount'] = null;
            $data['extra_cost_label'] = null;
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
