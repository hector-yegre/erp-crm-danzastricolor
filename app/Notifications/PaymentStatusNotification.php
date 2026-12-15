<?php

namespace App\Notifications;

use App\Models\Payment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa a la familia (representante o alumno adulto) la decisión sobre un
 * pago: aprobado con la razón cobrada y el recibo/factura en PDF adjunto,
 * o rechazado con su motivo.
 *
 * Síncrono a propósito: sin worker de cola, los correos no se entregarían.
 */
class PaymentStatusNotification extends Notification
{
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
        // 'database' primero para asegurar la campana aunque falle el envío SMTP.
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $studentName = trim(($this->payment->student?->first_name ?? '').' '.($this->payment->student?->last_name ?? ''));
        $amount = '$ '.number_format((float) $this->payment->amount_in_usd, 2).' USD';
        $concept = $this->payment->concept;

        if ($this->status === 'approved') {
            $this->payment->loadMissing(['student', 'studentFee']);

            $receiptPdf = Pdf::loadView('pdf.payment-receipt', ['payment' => $this->payment])->output();

            return (new MailMessage)
                ->subject($concept ? "Pago aprobado: {$concept} · {$studentName}" : 'Pago aprobado · Danzas Tricolor')
                ->greeting("¡Hola, {$notifiable->name}!")
                ->line('Confirmamos el pago de la razón **'.($concept ?: 'registrada')."** del estudiante **{$studentName}** por **{$amount}**.")
                ->line('**Método:** '.($this->payment->payment_method ?? '—').' · **Referencia:** '.($this->payment->reference_number ?? '—'))
                ->line($this->payment->studentFee
                    ? "La cuota del período {$this->payment->studentFee->period} ya está al día."
                    : 'Adjuntamos tu recibo oficial.')
                ->action('Ver mis pagos', url('/portal'))
                ->salutation('Escuela Integral Danzas Tricolor')
                ->attachData($receiptPdf, "Recibo_{$this->payment->id}.pdf", ['mime' => 'application/pdf']);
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
        $concept = $this->payment->concept;

        // Formato de campana de Filament (data->format = filament); sin esta
        // clave el componente DatabaseNotifications no muestra el aviso.
        return [
            'format' => 'filament',
            'status' => $approved ? 'success' : 'danger',
            'icon' => $approved ? 'heroicon-m-check-circle' : 'heroicon-m-x-circle',
            'title' => $approved ? 'Pago aprobado' : 'Comprobante rechazado',
            'body' => $approved
                ? ($concept ? "Razón: {$concept} · " : '')."{$studentName} pagó $ ".number_format((float) $this->payment->amount_in_usd, 2).' USD.'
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