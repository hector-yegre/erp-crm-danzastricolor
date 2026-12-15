<?php

namespace App\Services;

use App\Enums\FeeStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Notifications\FeeStatusNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Motor centralizado de verificación de vencimientos y envío de recordatorios
 * de pago (mensualidades y costos adicionales de clases eventuales).
 *
 * Compartido entre el cron diario (`fees:check-status`) y las acciones manuales
 * del panel administrativo (`/admin/student-fees` y `/admin/payments`).
 */
class PaymentReminderService
{
    /**
     * Evalúa vencimientos, marca cuotas en mora, envía recordatorios de mora
     * inicial/recurrente y envía recordatorios preventivos previos al vencimiento.
     *
     * @return array{
     *     marked_overdue: int,
     *     overdue_notified: int,
     *     recurring_overdue_notified: int,
     *     upcoming_notified: int,
     *     errors: int
     * }
     */
    public static function checkAndNotifyOverdueAndUpcoming(?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $reminderDays = StudentFeesService::reminderDaysBefore();
        $overdueInterval = StudentFeesService::overdueReminderIntervalDays();

        $stats = [
            'marked_overdue' => 0,
            'overdue_notified' => 0,
            'recurring_overdue_notified' => 0,
            'upcoming_notified' => 0,
            'errors' => 0,
        ];

        // 1. Marcar cuotas vencidas (superaron due_date + grace_days) de estudiantes activos.
        StudentFee::query()
            ->with(['student.representative.user', 'student.user', 'payments'])
            ->where('exonerated', false)
            ->whereIn('status', [FeeStatus::Pending->value, FeeStatus::PartiallyPaid->value])
            ->whereDate('due_date', '<', $today)
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->chunkById(100, function ($fees) use ($today, &$stats): void {
                $overdueIds = [];
                $overdueFees = [];

                foreach ($fees as $fee) {
                    if (! $fee->isEffectivelyOverdue($today)) {
                        continue;
                    }

                    $overdueIds[] = $fee->id;
                    $fee->status = FeeStatus::Overdue->value;
                    $overdueFees[] = $fee;
                }

                if ($overdueIds !== []) {
                    StudentFee::whereIn('id', $overdueIds)->update(['status' => FeeStatus::Overdue->value]);
                    $stats['marked_overdue'] += count($overdueIds);
                }

                foreach ($overdueFees as $fee) {
                    $result = self::dispatchFeeNotification($fee, 'overdue', force: true, referenceDate: $today);
                    if ($result === true) {
                        $stats['overdue_notified']++;
                    } elseif ($result === null) {
                        $stats['errors']++;
                    }
                }
            });

        // 2. Recordatorio recurrente de mora para cuotas que ya estaban overdue.
        if ($overdueInterval > 0) {
            StudentFee::query()
                ->with(['student.representative.user', 'student.user', 'payments'])
                ->where('exonerated', false)
                ->where('status', FeeStatus::Overdue->value)
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))
                ->chunkById(100, function ($fees) use ($today, $overdueInterval, &$stats): void {
                    foreach ($fees as $fee) {
                        $lastSent = $fee->last_reminder_sent_at?->copy()->startOfDay();

                        // Si se envió hoy (incluye las recién marcadas en paso 1), omitir.
                        if ($lastSent && $lastSent->gte($today)) {
                            continue;
                        }

                        // Si ya hubo un recordatorio previo, respetar intervalo configurado.
                        if ($lastSent && $lastSent->diffInDays($today) < $overdueInterval) {
                            continue;
                        }

                        // Si nunca se envió, esperar al menos el intervalo desde el vencimiento efectivo.
                        if (! $lastSent && $fee->due_date) {
                            $effectiveDue = $fee->due_date->copy()->addDays((int) ($fee->grace_days ?? 0))->startOfDay();
                            if ($effectiveDue->diffInDays($today) < $overdueInterval) {
                                continue;
                            }
                        }

                        $result = self::dispatchFeeNotification($fee, 'overdue', force: false, referenceDate: $today);
                        if ($result === true) {
                            $stats['recurring_overdue_notified']++;
                        } elseif ($result === null) {
                            $stats['errors']++;
                        }
                    }
                });
        }

        // 3. Recordatorio preventivo N días antes del vencimiento.
        if ($reminderDays > 0) {
            $reminderDate = $today->copy()->addDays($reminderDays);

            StudentFee::query()
                ->with(['student.representative.user', 'student.user', 'payments'])
                ->where('exonerated', false)
                ->whereIn('status', [FeeStatus::Pending->value, FeeStatus::PartiallyPaid->value])
                ->whereDate('due_date', $reminderDate)
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))
                ->chunkById(100, function ($fees) use ($today, &$stats): void {
                    foreach ($fees as $fee) {
                        $result = self::dispatchFeeNotification($fee, 'reminder', force: false, referenceDate: $today);
                        if ($result === true) {
                            $stats['upcoming_notified']++;
                        } elseif ($result === null) {
                            $stats['errors']++;
                        }
                    }
                });
        }

        return $stats;
    }

    /**
     * Envía un recordatorio manual de una mensualidad específica.
     * Devuelve false si la cuota no es cobrable o ya se notificó hoy (con $force = false).
     */
    public static function sendFeeReminder(StudentFee $fee, bool $force = false): bool
    {
        if ($fee->exonerated || $fee->status === FeeStatus::Paid->value) {
            return false;
        }

        $fee->loadMissing(['student.representative.user', 'student.user', 'payments']);

        if (! $fee->student) {
            return false;
        }

        $type = ($fee->status === FeeStatus::Overdue->value || $fee->isEffectivelyOverdue())
            ? 'overdue'
            : 'reminder';

        return self::dispatchFeeNotification($fee, $type, force: $force) === true;
    }

    /**
     * Envía un recordatorio manual de un costo adicional pendiente de clase eventual.
     */
    public static function sendClassCostReminder(Payment $payment, bool $force = false): bool
    {
        if ($payment->status !== PaymentStatus::Pending->value) {
            return false;
        }

        $payment->loadMissing(['student.representative.user', 'student.user', 'courseClassEnrollments.courseClass']);

        if (! $payment->student) {
            return false;
        }

        if (! $force && $payment->last_reminder_sent_at && $payment->last_reminder_sent_at->isToday()) {
            return false;
        }

        $className = $payment->courseClassEnrollments->first()?->courseClass?->name
            ?? $payment->concept
            ?? 'Clase eventual';

        $payment->student->notifyUser('class_cost_reminder', [
            'class_name' => $className,
            'concept' => $payment->concept ?? "Costo adicional: {$className}",
            'amount' => (float) $payment->amount_in_usd,
        ]);

        Payment::withoutTimestamps(fn () => $payment->update(['last_reminder_sent_at' => now()]));

        return true;
    }

    /**
     * Despacha `FeeStatusNotification` de forma segura (síncrona, con try/catch).
     * Retorna true si se envió, false si se omitió (sin destinatario o ya enviado hoy),
     * null si ocurrió un error de transporte.
     */
    private static function dispatchFeeNotification(
        StudentFee $fee,
        string $type,
        bool $force = false,
        ?Carbon $referenceDate = null,
    ): ?bool {
        $student = $fee->student;

        if (! $student) {
            return false;
        }

        $today = ($referenceDate ?? Carbon::today())->copy()->startOfDay();

        if (! $force && $fee->last_reminder_sent_at && $fee->last_reminder_sent_at->copy()->startOfDay()->gte($today)) {
            return false;
        }

        $notification = new FeeStatusNotification($fee, $type);
        $targetUsers = $student->notificationUsers()->filter(fn ($u) => filled($u->email));

        if ($targetUsers->isNotEmpty()) {
            $sentAny = false;
            $hadError = false;

            foreach ($targetUsers as $targetUser) {
                try {
                    $targetUser->notify($notification);
                    $sentAny = true;
                } catch (\Throwable $e) {
                    $hadError = true;
                    report($e);
                }
            }

            if ($sentAny) {
                StudentFee::withoutTimestamps(fn () => $fee->update(['last_reminder_sent_at' => now()]));

                return true;
            }

            return $hadError ? null : false;
        }

        $email = $student->getNotificationEmail();

        if (! $email) {
            return false;
        }

        try {
            Notification::route('mail', $email)->notify($notification);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        StudentFee::withoutTimestamps(fn () => $fee->update(['last_reminder_sent_at' => now()]));

        return true;
    }
}
