<?php

namespace App\Listeners;

use App\Enums\FeeStatus;
use App\Events\PaymentApproved;
use App\Models\StudentFee;

/**
 * Recalcula el estado de la cuota a partir de los pagos aprobados.
 * Idempotente: puede ejecutarse varias veces sin alterar el resultado.
 */
class ReconcileStudentFeePayment
{
    public function handle(PaymentApproved $event): void
    {
        $fee = $event->payment->studentFee;

        if (! $fee) {
            return; // Pago no vinculado a una cuota (ej. pago suelto de inscripción).
        }

        $approvedSum = (float) $fee->payments()
            ->where('status', 'approved')
            ->sum('amount_in_usd');

        $newStatus = match (true) {
            $approvedSum >= (float) $fee->amount => FeeStatus::Paid,
            $approvedSum > 0.0 => FeeStatus::PartiallyPaid,
            default => $fee->due_date->isPast() ? FeeStatus::Overdue : FeeStatus::Pending,
        };

        if ($fee->status !== $newStatus->value) {
            StudentFee::withoutTimestamps(fn () => $fee->update(['status' => $newStatus->value]));
        }
    }
}
