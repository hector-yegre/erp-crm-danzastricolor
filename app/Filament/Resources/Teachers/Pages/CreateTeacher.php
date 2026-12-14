<?php

namespace App\Filament\Resources\Teachers\Pages;

use App\Filament\Resources\Teachers\TeacherResource;
use App\Models\Teacher;
use App\Services\TeacherAccountService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateTeacher extends CreateRecord
{
    protected static string $resource = TeacherResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function afterCreate(): void
    {
        $raw = $this->form->getRawState();
        $teacher = $this->record;

        if (! ($raw['create_user'] ?? false)) {
            return;
        }

        if (! $teacher->email) {
            Notification::make()
                ->title('Docente creado sin cuenta de acceso')
                ->body('El docente no tiene correo registrado. Edita el docente y activa la cuenta para crearla.')
                ->warning()
                ->sendToDatabase(auth()->user());
            session()->flash('createUserFailed', true);

            return;
        }

        $password = ($raw['password_input'] ?? null) ?: null;
        $account = TeacherAccountService::ensure($teacher, $password);

        if ($account) {
            Notification::make()
                ->title('Cuenta de acceso creada')
                ->body("{$teacher->first_name} {$teacher->last_name} ya puede entrar al panel docente (/tbprofesor). Se le envió un enlace por correo para establecer su contraseña.")
                ->success()
                ->sendToDatabase(auth()->user());
        }
    }
}