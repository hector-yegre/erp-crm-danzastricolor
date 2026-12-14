<?php

namespace App\Filament\Resources\Teachers\Pages;

use App\Filament\Resources\Teachers\TeacherResource;
use App\Services\TeacherAccountService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditTeacher extends EditRecord
{
    protected static string $resource = TeacherResource::class;

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Información del Docente';
    }

    public function getContentTabIcon(): ?string
    {
        return 'heroicon-o-user';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function afterSave(): void
    {
        $raw = $this->form->getRawState();
        $teacher = $this->record;

        if (! ($raw['create_user'] ?? false)) {
            return;
        }

        if (! $teacher->email) {
            Notification::make()
                ->title('No se pudo crear la cuenta de acceso')
                ->body('El docente no tiene un correo electrónico registrado. Agrega su correo para crear la cuenta.')
                ->warning()
                ->sendToDatabase(auth()->user());

            return;
        }

        $password = ($raw['password_input'] ?? null) ?: null;
        $account = TeacherAccountService::ensure($teacher, $password);

        if ($account) {
            Notification::make()
                ->title($account->wasRecentlyCreated ? 'Cuenta de acceso creada' : 'Cuenta de acceso lista')
                ->body("{$teacher->first_name} {$teacher->last_name} puede entrar al panel docente (/tbprofesor).")
                ->success()
                ->sendToDatabase(auth()->user());
        }
    }
}