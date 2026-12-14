<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\StudentResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewStudent extends ViewRecord
{
    protected static string $resource = StudentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('academicRecordPdf')
                ->label('Récord Académico (PDF)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('info')
                ->url(fn (): string => route('admin.students.academic-record', ['student' => $this->getRecord()->getKey()]))
                ->openUrlInNewTab(),

            EditAction::make()
                ->label('Editar Información'),
        ];
    }

    // Activa la integración de pestañas combinadas
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Información Personal';
    }

    public function getContentTabIcon(): ?string
    {
        return 'heroicon-o-user';
    }

    // Fuerza a que el contenedor de pestañas ocupe el 100% y se alinee a la derecha/extienda
    public function getRelationManagerTabsTranslatableContentDriver(): ?array
    {
        return null;
    }
}
