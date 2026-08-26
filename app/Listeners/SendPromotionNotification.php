<?php

namespace App\Listeners;

use App\Events\StudentPromoted;
use App\Models\AcademicLevel;
use App\Models\Student;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Notifica al representante (o alumno adulto) por correo cuando el estudiante
 * avanza a un nuevo nivel académico. Se ejecuta en cola y tras el commit.
 */
class SendPromotionNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public bool $afterCommit = true;

    public function handle(StudentPromoted $event): void
    {
        $student = Student::find($event->studentId);
        $level = AcademicLevel::find($event->academicLevelId);

        if (! $student || ! $level) {
            return; // El estudiante o nivel fueron eliminados: nada que notificar.
        }

        $recipient = $student->representative?->user ?? $student->user;

        if (! $recipient?->email) {
            return; // Sin cuenta asociada todavía (flujo de invitación manual).
        }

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
                    ->action('Ir al panel', url('/admin'))
                    ->salutation('Escuela Integral Danzas Tricolor');
            }
        });
    }
}
