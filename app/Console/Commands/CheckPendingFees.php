<?php

namespace App\Console\Commands;

use App\Models\StudentFee;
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
        StudentFee::whereIn('status', ['pending', 'partially_paid'])
            ->whereDate('due_date', '<', $today)
            ->chunkById(100, function ($fees) {
                foreach ($fees as $fee) {
                    $fee->update(['status' => 'overdue']);
                    
                    // Lógica corregida: Buscar representante O el usuario del estudiante
                    $targetUser = $fee->student->representative?->user 
                        ?? $fee->student->user;

                    if ($targetUser) {
                        $targetUser->notify(new FeeStatusNotification($fee, 'overdue'));
                    }
                }
            });

        // 2. Recordatorio 3 días antes del vencimiento
        $reminderDate = $today->copy()->addDays(3);
        StudentFee::where('status', 'pending')
            ->whereDate('due_date', $reminderDate)
            ->chunkById(100, function ($fees) {
                foreach ($fees as $fee) {
                    // Lógica corregida: Buscar representante O el usuario del estudiante
                    $targetUser = $fee->student->representative?->user 
                        ?? $fee->student->user;

                    if ($targetUser) {
                        $targetUser->notify(new FeeStatusNotification($fee, 'reminder'));
                    }
                }
            });

        $this->info('Verificación y envío de notificaciones de cuotas completado.');
    }
}