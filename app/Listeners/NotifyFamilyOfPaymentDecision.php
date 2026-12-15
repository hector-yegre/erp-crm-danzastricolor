<?php

namespace App\Listeners;

use App\Events\PaymentStatusChanged;
use App\Notifications\PaymentStatusNotification;

/**
 * Notifica a la familia la decisión sobre su comprobante.
 * Síncrono a propósito: solo resuelve destinatario y encola la notificación
 * (el envío SMTP pesado ya va en cola por la propia Notification).
 */
class NotifyFamilyOfPaymentDecision
{
    public function handle(PaymentStatusChanged $event): void
    {
        // Solo transiciones visibles para la familia; la creación 'pending'
        // no notifica (ellos mismos acaban de subir el comprobante).
        if (! in_array($event->to, ['approved', 'rejected'], true)) {
            return;
        }

        $recipients = $event->payment->student?->notificationUsers()->filter(fn ($u) => filled($u->email));

        if (! $recipients || $recipients->isEmpty()) {
            return; // Sin cuenta asociada todavía.
        }

        $notification = new PaymentStatusNotification(
            payment: $event->payment,
            status: $event->to,
            reason: $event->to === 'rejected' ? $event->payment->rejection_reason : null,
        );

        foreach ($recipients as $recipient) {
            try {
                $recipient->notify($notification);
            } catch (\Throwable $e) {
                // Un fallo de transporte SMTP nunca debe abortar ni revertir la transacción
                // de inscripción o de aprobación/rechazo de un pago.
                report($e);
            }
        }
    }
}
