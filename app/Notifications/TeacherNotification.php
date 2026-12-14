<?php

namespace App\Notifications;

use App\Enums\TeacherClassRole;
use App\Models\Teacher;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Notificaciones del docente (correo + campana del panel /tbprofesor).
 *
 * Tipos soportados:
 *  - class_assigned  : le asignaron / reactivaron una clase.
 *  - class_removed   : le retiraron o finalizaron una clase.
 *  - charge          : participa como estudiante y SÍ se le cobra (no exonerado).
 *  - exoneration     : participa como estudiante y quedó exonerado (beca).
 *  - payment         : se le registró el pago de una mensualidad.
 *  - account         : se le creó la cuenta de acceso.
 */
class TeacherNotification extends Notification
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $type,
        public Teacher $teacher,
        public array $data = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        // Síncrono (sin cola) para que la campana y el correo queden visibles
        // de inmediato, sin depender de un worker activo.
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $notifiable->name;

        switch ($this->type) {
            case 'class_assigned':
                return (new MailMessage)
                    ->subject('Nueva asignación de clase - Danzas Tricolor')
                    ->greeting("¡Hola, {$name}!")
                    ->line('Se te asignó una nueva clase:')
                    ->line('**Clase:** '.($this->data['class_name'] ?? 'Sin especificar'))
                    ->line('**Rol:** '.($this->data['role'] ?? 'Docente'))
                    ->line('**Desde:** '.($this->data['assigned_at'] ?? 'hoy'))
                    ->action('Ver mis clases', url('/tbprofesor'))
                    ->salutation('Escuela Integral Danzas Tricolor');

            case 'class_removed':
                return (new MailMessage)
                    ->subject('Asignación de clase finalizada - Danzas Tricolor')
                    ->greeting("Hola, {$name}")
                    ->line('Se finalizó tu asignación en la clase: **'.($this->data['class_name'] ?? 'Sin especificar').'**.')
                    ->line($this->data['reason'] ?? 'El registro queda en tu historial de asignaciones.')
                    ->action('Ver mis clases', url('/tbprofesor'))
                    ->salutation('Escuela Integral Danzas Tricolor');

            case 'charge':
                return (new MailMessage)
                    ->subject('Cobro de formación académica - Danzas Tricolor')
                    ->greeting("Hola, {$name}")
                    ->line('Te corresponde el pago de las mensualidades/cuotas por participar como estudiante en la clase: **'.($this->data['class_name'] ?? 'Sin especificar').'**.')
                    ->line('No estás exonerado/a de este cobro. Revisa tus cuotas pendientes en la academia.')
                    ->action('Ir al panel docente', url('/tbprofesor'))
                    ->salutation('Escuela Integral Danzas Tricolor');

            case 'exoneration':
                return (new MailMessage)
                    ->subject('Beca / Exoneración aplicada - Danzas Tricolor')
                    ->greeting("¡Buenas noticias, {$name}!")
                    ->line('Quedaste exonerado/a de las mensualidades/cuotas por participar como estudiante en la clase: **'.($this->data['class_name'] ?? 'Sin especificar').'**.')
                    ->line('**Motivo:** '.($this->data['reason'] ?? 'No especificado.'))
                    ->line('No se te generarán cargos por esta formación mientras la exoneración esté vigente.')
                    ->action('Ir al panel docente', url('/tbprofesor'))
                    ->salutation('Escuela Integral Danzas Tricolor');

            case 'payment':
                $amount = '$ '.number_format((float) ($this->data['amount'] ?? 0), 2).' USD';

                return (new MailMessage)
                    ->subject('Pago de mensualidad recibido - Danzas Tricolor')
                    ->greeting("¡Hola, {$name}!")
                    ->line('Registramos el pago de tu mensualidad:')
                    ->line('**Período:** '.($this->data['period'] ?? '—'))
                    ->line('**Monto:** '.$amount)
                    ->line('¡Gracias por tu dedicación!')
                    ->action('Ver mis avisos', url('/tbprofesor'))
                    ->salutation('Escuela Integral Danzas Tricolor');

            case 'account':
            default:
                return (new MailMessage)
                    ->subject('Tu cuenta de acceso Docente - Danzas Tricolor')
                    ->greeting("¡Hola, {$name}!")
                    ->line('Se creó tu cuenta de acceso al panel docente.')
                    ->line('Desde ahí podrás consultar tus clases, tus estudiantes y tu formación académica, y recibirás los avisos de tus asignaciones, cobros y pagos.')
                    ->line('Usa tu correo y la contraseña para entrar. Para establecer tu contraseña, pulsa el botón:')
                    ->action('Establecer mi contraseña', $this->setPasswordUrl($notifiable))
                    ->salutation('Escuela Integral Danzas Tricolor');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $class = $this->data['class_name'] ?? null;

        $config = match ($this->type) {
            'class_assigned' => [
                'status' => 'success',
                'icon' => 'heroicon-m-check-badge',
                'title' => 'Nueva clase asignada',
                'body' => "Te asignaron la clase {$class} como ".($this->data['role'] ?? 'docente').'.',
            ],
            'class_removed' => [
                'status' => 'warning',
                'icon' => 'heroicon-m-x-circle',
                'title' => 'Asignación finalizada',
                'body' => "Se finalizó tu asignación en la clase {$class}.",
            ],
            'charge' => [
                'status' => 'warning',
                'icon' => 'heroicon-m-banknotes',
                'title' => 'Cobro de formación académica',
                'body' => "Participas como estudiante en {$class} y NO estás exonerado/a: te corresponde el pago de mensualidades/cuotas.",
            ],
            'exoneration' => [
                'status' => 'info',
                'icon' => 'heroicon-m-academic-cap',
                'title' => 'Beca / Exoneración aplicada',
                'body' => "Quedaste exonerado/a de mensualidades/cuotas en {$class}.".($this->data['reason'] ? ' Motivo: '.$this->data['reason'] : ''),
            ],
            'payment' => [
                'status' => 'success',
                'icon' => 'heroicon-m-check-circle',
                'title' => 'Mensualidad pagada',
                'body' => 'Se registró tu pago de mensualidad ('.($this->data['period'] ?? '—').') por $ '.number_format((float) ($this->data['amount'] ?? 0), 2).' USD.',
            ],
            'account' => [
                'status' => 'info',
                'icon' => 'heroicon-m-user-plus',
                'title' => 'Cuenta de acceso creada',
                'body' => 'Ya puedes entrar al panel docente con tu correo. Establece tu contraseña con el enlace enviado.',
            ],
            default => [
                'status' => 'info',
                'icon' => 'heroicon-m-information-circle',
                'title' => 'Aviso',
                'body' => 'Tienes un nuevo aviso de Danzas Tricolor.',
            ],
        };

        return array_merge($config, [
            'format' => 'filament',
            'actions' => [
                [
                    'name' => 'panel-docente',
                    'label' => 'Ir al panel docente',
                    'url' => url('/tbprofesor'),
                    'color' => 'primary',
                    'shouldClose' => true,
                ],
            ],
        ]);
    }

    /**
     * Genera el enlace firmado para establecer la contraseña (solo tipo account).
     */
    protected function setPasswordUrl(object $notifiable): string
    {
        if (! empty($this->data['set_password_url'])) {
            return (string) $this->data['set_password_url'];
        }

        $setPassPath = URL::temporarySignedRoute(
            'password.set',
            now()->addDays(7),
            ['user' => $notifiable->id],
            absolute: false,
        );

        $root = rtrim(request()->getSchemeAndHttpHost() ?: rtrim(config('app.url'), '/'), '/');

        return $root.$setPassPath;
    }

    /**
     * Etiqueta legible del rol para la plantilla de asignación.
     */
    public static function roleLabel(?string $role): string
    {
        return TeacherClassRole::tryFrom((string) $role)?->getLabel() ?? 'Docente';
    }
}