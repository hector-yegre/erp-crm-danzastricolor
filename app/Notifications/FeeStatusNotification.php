<?php

namespace App\Notifications;

use App\Models\StudentFee;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FeeStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public StudentFee $fee,
        public string $type // 'reminder' o 'overdue'
    ) {}

    public function via($notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail($notifiable): MailMessage
    {
        $studentName = $this->fee->student->full_name ?? 'el estudiante';
        $period = $this->fee->period;
        $amount = number_format($this->fee->amount, 2);

        if ($this->type === 'overdue') {
            return (new MailMessage)
                ->error()
                ->subject("Cuota Vencida - Período {$period}")
                ->line("Le informamos que la cuota correspondiente a {$studentName} del período {$period} por un monto de \${$amount} se encuentra VENCIDA.")
                ->line("Fecha límite era: {$this->fee->due_date->format('d/m/Y')}")
                ->action('Ver Estado de Cuenta', url('/admin/student-fees'));
        }

        return (new MailMessage)
            ->subject("📌 Recordatorio de Pago - Período {$period}")
            ->line("Le recordamos que la cuota de {$studentName} correspondiente al período {$period} por un monto de \${$amount} está próxima a vencer.")
            ->line("Fecha límite de pago: {$this->fee->due_date->format('d/m/Y')}")
            ->action('Ver Estado de Cuenta', url('/admin/student-fees'));
    }

    public function toArray($notifiable): array
    {
        return [
            'fee_id' => $this->fee->id,
            'period' => $this->fee->period,
            'amount' => $this->fee->amount,
            'status' => $this->fee->status,
            'message' => $this->type === 'overdue' 
                ? "La cuota {$this->fee->period} está vencida." 
                : "Recordatorio de pago para la cuota {$this->fee->period}.",
        ];
    }
}