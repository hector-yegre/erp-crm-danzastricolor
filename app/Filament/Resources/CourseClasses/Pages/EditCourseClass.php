<?php

namespace App\Filament\Resources\CourseClasses\Pages;

use App\Filament\Resources\CourseClasses\CourseClassResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditCourseClass extends EditRecord
{
    protected static string $resource = CourseClassResource::class;
    public function getContentTabLabel(): ?string
    {
        return 'Información de la Clase';
    }
    protected function getHeaderActions(): array
    {
        return [
            //ViewAction::make(),
            DeleteAction::make(),
        ];
    }
    public function hasCombinedRelationManagerWithForm(): bool
    {
        return false;
    }
}
