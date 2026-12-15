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

        $recipient = $event->payment->student?->notificationUser();

        if (! $recipient?->email) {
            return; // Sin cuenta asociada todavía.
        }

        try {
            $recipient->notify(new PaymentStatusNotification(
                payment: $event->payment,
                status: $event->to,
                reason: $event->to === 'rejected' ? $event->payment->rejection_reason : null,
            ));
        } catch (\Throwable $e) {
            // Un fallo de transporte SMTP nunca debe abortar ni revertir la transacción
            // de inscripción o de aprobación/rechazo de un pago.
            report($e);
        }
    }
}
