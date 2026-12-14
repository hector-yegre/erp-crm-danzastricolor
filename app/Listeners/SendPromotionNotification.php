<?php

namespace App\Listeners;

use App\Events\StudentPromoted;
use App\Models\AcademicLevel;
use App\Models\Student;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification as BaseNotification;

/**
 * Notifica al destinatario del estudiante (representante si es menor, o el
 * propio estudiante si es adulto) por correo y campana del portal cuando avanza
 * a un nuevo nivel académico. Se ejecuta de forma SÍNCRONA a propósito: el
 * sistema no tiene worker de cola, así el aviso llega de inmediato.
 */
class SendPromotionNotification
{
    public function handle(StudentPromoted $event): void
    {
        $student = Student::find($event->studentId);
        $level = AcademicLevel::find($event->academicLevelId);

        if (! $student || ! $level) {
            return; // El estudiante o nivel fueron eliminados: nada que notificar.
        }

        $recipient = $student->notificationUser();

        if (! $recipient?->email) {
            return; // Sin cuenta asociada todavía (flujo de invitación manual).
        }

        try {
            $recipient->notify( new class($student, $level ) extends BaseNotification
            {
            public function __construct(
                private Student $student,
                private AcademicLevel $level,
            ) {}

            /** @return array<int, string> */
            public function via(object $notifiable): array
            {
                // Correo + campana del portal (databaseNotifications).
                return ['mail', 'database'];
            }

            /** @return array<string, mixed> */
            public function toArray(object $notifiable): array
            {
                // Formato de campana de Filament (data->format = filament).
                return [
                    'format' => 'filament',
                    'status' => 'success',
                    'icon' => 'heroicon-m-academic-cap',
                    'title' => 'Avance de nivel',
                    'body' => "{$this->student->first_name} {$this->student->last_name} ahora está en {$this->level->name}.",
                    'actions' => [
                        [
                            'name' => 'ir-portal',
                            'label' => 'Ir al portal',
                            'url' => url('/portal'),
                            'color' => 'primary',
                            'shouldClose' => true,
                        ],
                    ],
                ];
            }

            public function toMail(object $notifiable): MailMessage
            {
                return (new MailMessage)
                    ->subject('Avance de nivel - Danzas Tricolor')
                    ->greeting("¡Hola, {$notifiable->name}!")
                    ->line("Te informamos que **{$this->student->first_name} {$this->student->last_name}** ha sido asignado a un nuevo nivel académico:")
                    ->line("**Nivel:** {$this->level->name}")
                    ->line('Puedes consultar los detalles desde el panel de la academia.')
                    ->action('Ir al portal', url('/portal'))
                    ->salutation('Escuela Integral Danzas Tricolor');
            }
        });
        } catch (\Throwable $e) {
            // Nunca debe bloquear la asignación de nivel si falla el canal de
            // notificación (SMTP caído, etc). Se registra y se continúa.
            report($e);
        }
    }
}
