<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa a la familia (representante o alumno adulto) la decisión del
 * personal sobre un comprobante: aprobado o rechazado (con motivo).
 */
class PaymentStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public function __construct(
        public Payment $payment,
        public string $status,
        public ?string $reason = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        // Correo + campana del portal.
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $studentName = trim(($this->payment->student?->first_name ?? '').' '.($this->payment->student?->last_name ?? ''));
        $amount = '$ '.number_format((float) $this->payment->amount_in_usd, 2).' USD';

        if ($this->status === 'approved') {
            return (new MailMessage)
                ->subject('Pago aprobado - Danzas Tricolor')
                ->greeting("¡Buenas noticias, {$notifiable->name}!")
                ->line("El comprobante de pago de **{$studentName}** por **{$amount}** fue revisado y **APROBADO**.")
                ->line($this->payment->studentFee
                    ? "La cuota del período {$this->payment->studentFee->period} ya refleja tu abono."
                    : 'El pago quedó registrado correctamente.')
                ->action('Ver mis pagos', url('/portal'))
                ->salutation('Escuela Integral Danzas Tricolor');
        }

        return (new MailMessage)
            ->subject('Comprobante rechazado - Danzas Tricolor')
            ->greeting("Hola, {$notifiable->name}")
            ->line("El comprobante de pago de **{$studentName}** por **{$amount}** no pudo ser aprobado.")
            ->line('**Motivo:** '.($this->reason ?: 'No especificado.'))
            ->line('Por favor sube un nuevo comprobante desde el portal familiar.')
            ->action('Ir al portal', url('/portal'))
            ->salutation('Escuela Integral Danzas Tricolor');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $studentName = trim(($this->payment->student?->first_name ?? '').' '.($this->payment->student?->last_name ?? ''));
        $approved = $this->status === 'approved';

        // Formato de campana de Filament (data->format = filament); sin esta
        // clave el componente DatabaseNotifications no muestra el aviso.
        return [
            'format' => 'filament',
            'status' => $approved ? 'success' : 'danger',
            'icon' => $approved ? 'heroicon-m-check-circle' : 'heroicon-m-x-circle',
            'title' => $approved ? 'Pago aprobado' : 'Comprobante rechazado',
            'body' => $approved
                ? "{$studentName}: tu pago de $ ".number_format((float) $this->payment->amount_in_usd, 2).' USD fue aprobado.'
                : "{$studentName}: ".($this->reason ?: 'tu comprobante fue rechazado.').' Sube uno nuevo desde el portal.',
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
}
