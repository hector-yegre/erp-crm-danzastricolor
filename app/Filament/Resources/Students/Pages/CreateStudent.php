<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\StudentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStudent extends CreateRecord
{
    protected static string $resource = StudentResource::class;
    protected function afterCreate(): void
    {
        $levelId = $this->data['academic_level_id'] ?? null;

        if ($levelId) {
            $this->record->academicLevels()->attach($levelId, [
                'user_id' => auth()->id(),
                'status' => 'active',
                'started_at' => $this->record->registration_date ?? now(),
            ]);
        }
    }
}
