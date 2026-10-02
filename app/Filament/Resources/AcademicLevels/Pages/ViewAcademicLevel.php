<?php

namespace App\Filament\Resources\AcademicLevels\Pages;

use App\Filament\Resources\AcademicLevels\AcademicLevelResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAcademicLevel extends ViewRecord
{
    protected static string $resource = AcademicLevelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
