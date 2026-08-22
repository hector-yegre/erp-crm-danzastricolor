<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Avisa al personal en su campana del panel admin que una familia subio
 * un comprobante de pago pendiente de revision.
 */
class NewPaymentProofNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public function __construct(
        public Payment $payment,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        // Solo campana del panel admin; el correo no es necesario aqui.
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $p = $this->payment;
        $studentName = trim(($p->student?->first_name ?? '').' '.($p->student?->last_name ?? ''));

        return [
            'title' => 'Nuevo comprobante de pago',
            'body' => "{$studentName} · $ ".number_format((float) $p->amount_in_usd, 2)." USD · espera aprobación.",
            'url' => '/admin/payments',
        ];
    }
}
