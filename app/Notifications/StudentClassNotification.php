<?php

namespace App\Notifications;

use App\Models\Student;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification as BaseNotification;

/**
 * Notificación del estudiante/representante por asignación o cambios en una
 * clase (inscripción, actualización, desvinculación). Se envía de forma
 * síncrona (correo + campana del portal) sin depender de un worker de cola.
 */
class StudentClassNotification extends BaseNotification
{
    use Queueable;

    /** @param  array<string, mixed>  $data */
    public function __construct(
        private string $type,
        private Student $student,
        private array $data = [],
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $className = $this->data['class_name'] ?? null;
        $name = $this->student->first_name.' '.$this->student->last_name;

        return match ($this->type) {
            'class_assigned' => $this->filamentDatabase(
                icon: 'heroicon-m-check-badge',
                status: 'success',
                title: 'Inscripción en clase',
                body: "{$name} fue inscrito/a en la clase {$className}.",
            ),
            'class_updated' => $this->filamentDatabase(
                icon: 'heroicon-m-pencil-square',
                status: 'info',
                title: 'Actualización de inscripción',
                body: "La inscripción de {$name} en la clase {$className} fue actualizada.",
            ),
            'class_cost' => $this->filamentDatabase(
                icon: 'heroicon-m-banknotes',
                status: 'warning',
                title: 'Costo adicional de clase',
                body: "Se generó un pago por el costo adicional de la clase {$className} para {$name}. Puedes pagarlo desde el portal.",
            ),
            'class_cost_reminder' => $this->filamentDatabase(
                icon: 'heroicon-m-bell-alert',
                status: 'warning',
                title: 'Recordatorio de pago de clase',
                body: "Tienes pendiente el pago de {$className} para {$name} ($ ".number_format((float) ($this->data['amount'] ?? 0), 2).' USD). Puedes subir tu comprobante en el portal.',
            ),
            'class_transferred' => $this->filamentDatabase(
                icon: 'heroicon-m-arrows-right-left',
                status: 'info',
                title: 'Cambio de clase',
                body: "{$name} fue cambiado/a de la clase ".($this->data['from_class_name'] ?? 'anterior')." a {$className}.",
            ),
            default => $this->filamentDatabase(
                icon: 'heroicon-m-x-circle',
                status: 'danger',
                title: 'Desvinculación de clase',
                body: "{$name} ya no está inscrito/a en la clase {$className}.",
            ),
        };
    }

    /** @return array<string, mixed> */
    private function filamentDatabase(string $icon, string $status, string $title, string $body): array
    {
        return [
            'format' => 'filament',
            'status' => $status,
            'icon' => $icon,
            'title' => $title,
            'body' => $body,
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
        $className = $this->data['class_name'] ?? null;
        $name = $this->student->first_name.' '.$this->student->last_name;

        return match ($this->type) {
            'class_assigned' => (new MailMessage)
                ->subject('Inscripción en clase - Danzas Tricolor')
                ->greeting("¡Hola, {$notifiable->name}!")
                ->line("Te informamos que **{$name}** ha sido inscrito/a en la clase **{$className}**.")
                ->line('Puedes consultar los detalles y el calendario de pagos desde el panel de la academia.')
                ->action('Ir al panel', url('/portal'))
                ->salutation('Escuela Integral Danzas Tricolor'),

            'class_updated' => (new MailMessage)
                ->subject('Actualización de inscripción - Danzas Tricolor')
                ->greeting("¡Hola, {$notifiable->name}!")
                ->line("Se actualizó la información de la inscripción de **{$name}** en la clase **{$className}**.")
                ->line('Revisa los detalles desde el panel de la academia.')
                ->action('Ir al panel', url('/portal'))
                ->salutation('Escuela Integral Danzas Tricolor'),

            'class_cost' => (new MailMessage)
                ->subject('Costo adicional de clase - Danzas Tricolor')
                ->greeting("¡Hola, {$notifiable->name}!")
                ->line("Se generó un pago por el **costo adicional** de la clase **{$className}** para **{$name}**.")
                ->line('Puedes pagarlo desde el panel de la academia subiendo tu comprobante.')
                ->action('Ir al panel', url('/portal'))
                ->salutation('Escuela Integral Danzas Tricolor'),

            'class_cost_reminder' => (new MailMessage)
                ->subject('Recordatorio de pago de clase - Danzas Tricolor')
                ->greeting("¡Hola, {$notifiable->name}!")
                ->line("Te recordamos que está pendiente el pago de **".($this->data['concept'] ?? $className)."** para **{$name}**.")
                ->line('**Monto pendiente:** $ '.number_format((float) ($this->data['amount'] ?? 0), 2).' USD')
                ->line('Puedes registrar tu comprobante de pago directamente desde el portal.')
                ->action('Ir al portal', url('/portal'))
                ->salutation('Escuela Integral Danzas Tricolor'),

            'class_transferred' => (new MailMessage)
                ->subject('Cambio de clase - Danzas Tricolor')
                ->greeting("¡Hola, {$notifiable->name}!")
                ->line("Te informamos que **{$name}** fue transferido/a de la clase **".($this->data['from_class_name'] ?? 'anterior')."** a la clase **{$className}**.")
                ->line('Su historial académico conserva el registro completo de ambas clases.')
                ->action('Ir al portal', url('/portal'))
                ->salutation('Escuela Integral Danzas Tricolor'),

            default => (new MailMessage)
                ->subject('Desvinculación de clase - Danzas Tricolor')
                ->greeting("¡Hola, {$notifiable->name}!")
                ->line("Te informamos que **{$name}** ya no está inscrito/a en la clase **{$className}**.")
                ->line('Cualquier duda, contáctanos por la vía de siempre.')
                ->action('Ir al panel', url('/portal'))
                ->salutation('Escuela Integral Danzas Tricolor'),
        };
    }
}