<?php

namespace App\Notifications;

use App\Models\Student;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification as BaseNotification;

/**
 * Avisa al representante (cuenta ya existente en el portal) que se le asignó
 * un nuevo estudiante, cuyas cuotas, mensualidades y clases puede consultar.
 * Se envía de forma síncrona (correo + campana del portal).
 */
class StudentAssignedNotification extends BaseNotification
{
    use Queueable;

    public function __construct(
        public Student $student,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $name = $this->student->first_name.' '.$this->student->last_name;

        return [
            'format' => 'filament',
            'status' => 'success',
            'icon' => 'heroicon-m-user-plus',
            'title' => 'Nuevo estudiante asignado',
            'body' => "Se te asignó un nuevo estudiante: {$name}. Ya puedes ver sus cuotas, mensualidades y clases desde el portal.",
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
        $name = $this->student->first_name.' '.$this->student->last_name;

        return (new MailMessage)
            ->subject('Nuevo estudiante asignado - Danzas Tricolor')
            ->greeting("¡Hola, {$notifiable->name}!")
            ->line("Se te ha asignado un nuevo estudiante: **{$name}**.")
            ->line('Desde el portal puedes consultar sus mensualidades, clases y realizar pagos. Recuerda que puedes tener más de un estudiante vinculado a tu cuenta.')
            ->action('Ver mis estudiantes', url('/portal'))
            ->salutation('Escuela Integral Danzas Tricolor');
    }
}