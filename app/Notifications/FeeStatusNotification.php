<?php

namespace App\Notifications;

use App\Models\StudentFee;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notificación síncrona (correo + campana del portal) para recordatorios
 * preventivos y avisos de mora de cuotas mensuales.
 */
class FeeStatusNotification extends Notification
{
    public function __construct(
        public StudentFee $fee,
        public string $type // 'reminder' o 'overdue'
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $studentName = $this->fee->student?->full_name ?? 'el estudiante';
        $period = $this->fee->period;
        $baseAmount = number_format((float) $this->fee->amount, 2);
        $surcharge = $this->fee->surchargeAmount();
        $remaining = number_format($this->fee->remainingBalance(), 2);
        $dueDate = $this->fee->due_date?->format('d/m/Y') ?? '—';

        if ($this->type === 'overdue') {
            $mail = (new MailMessage)
                ->error()
                ->subject("Cuota Vencida - Período {$period} · Danzas Tricolor")
                ->greeting('¡Hola!')
                ->line("Le informamos que la mensualidad correspondiente a **{$studentName}** del período **{$period}** se encuentra **VENCIDA**.")
                ->line("Monto base: \${$baseAmount} USD".($surcharge > 0 ? ' · Recargo por mora: $'.number_format($surcharge, 2).' USD' : ''))
                ->line("**Saldo pendiente por pagar: \${$remaining} USD**")
                ->line("Fecha límite original: {$dueDate}");

            return $mail
                ->action('Ir al Portal y Subir Comprobante', url('/portal'))
                ->salutation('Escuela Integral Danzas Tricolor');
        }

        return (new MailMessage)
            ->subject("Recordatorio de Pago - Período {$period} · Danzas Tricolor")
            ->greeting('¡Hola!')
            ->line("Le recordamos que la mensualidad de **{$studentName}** correspondiente al período **{$period}** está próxima a vencer.")
            ->line("**Saldo pendiente por pagar: \${$remaining} USD**")
            ->line("Fecha límite de pago: {$dueDate}")
            ->action('Ir al Portal y Subir Comprobante', url('/portal'))
            ->salutation('Escuela Integral Danzas Tricolor');
    }

    /**
     * Formato compatible con la campana de notificaciones de Filament (`format = filament`).
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $studentName = $this->fee->student?->full_name ?? 'Estudiante';
        $remaining = number_format($this->fee->remainingBalance(), 2);
        $isOverdue = $this->type === 'overdue';

        return [
            'format' => 'filament',
            'status' => $isOverdue ? 'danger' : 'warning',
            'icon' => $isOverdue ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-bell-alert',
            'title' => $isOverdue
                ? "Cuota vencida ({$this->fee->period})"
                : "Recordatorio de pago ({$this->fee->period})",
            'body' => $isOverdue
                ? "{$studentName}: la cuota {$this->fee->period} está vencida. Saldo pendiente: \${$remaining} USD."
                : "{$studentName}: la cuota {$this->fee->period} vence el ".($this->fee->due_date?->format('d/m/Y') ?? '—').". Saldo pendiente: \${$remaining} USD.",
            'actions' => [
                [
                    'name' => 'ir-portal',
                    'label' => 'Ir al portal',
                    'url' => url('/portal'),
                    'color' => 'primary',
                    'shouldClose' => true,
                ],
            ],
            'fee_id' => $this->fee->id,
            'period' => $this->fee->period,
            'amount' => (float) $this->fee->amount,
            'remaining_balance' => $this->fee->remainingBalance(),
        ];
    }
}
