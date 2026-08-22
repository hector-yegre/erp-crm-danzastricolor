<?php

namespace App\Console\Commands;

use App\Models\StudentFee;
use App\Models\User;
use App\Notifications\FeeStatusNotification;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CheckPendingFees extends Command
{
    protected $signature = 'fees:check-status';
    protected $description = 'Verifica cuotas vencidas y envía recordatorios automáticos de pago.';

    public function handle(): void
    {
        $today = Carbon::today();

        // 1. Marcar cuotas como VENCIDAS ('overdue') si superaron la fecha límite
        StudentFee::query()
            ->with(['student.representative.user', 'student.user'])
            ->whereIn('status', ['pending', 'partially_paid'])
            ->whereDate('due_date', '<', $today)
            ->chunkById(100, function ($fees) {
                // Actualización en bloque (1 query por chunk) en vez de una por fila
                StudentFee::whereIn('id', $fees->pluck('id'))->update(['status' => 'overdue']);

                foreach ($fees as $fee) {
                    // Reflejamos el nuevo estado en el modelo para las notificaciones
                    $fee->status = 'overdue';

                    $this->notifyTarget($fee, 'overdue');
                }
            });

        // 2. Recordatorio 3 días antes del vencimiento
        $reminderDate = $today->copy()->addDays(3);
        StudentFee::query()
            ->with(['student.representative.user', 'student.user'])
            ->where('status', 'pending')
            ->whereDate('due_date', $reminderDate)
            ->chunkById(100, function ($fees) {
                foreach ($fees as $fee) {
                    $this->notifyTarget($fee, 'reminder');
                }
            });

        $this->info('Verificación y envío de notificaciones de cuotas completado.');
    }

    /**
     * Notifica al representante (si es menor) o al propio estudiante.
     */
    private function notifyTarget(StudentFee $fee, string $type): void
    {
        /** @var User|null $targetUser */
        $targetUser = $fee->student->representative?->user
            ?? $fee->student->user;

        $targetUser?->notify(new FeeStatusNotification($fee, $type));
    }
}
