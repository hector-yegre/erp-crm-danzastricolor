<?php

namespace App\Console\Commands;

use App\Services\PaymentReminderService;
use Illuminate\Console\Command;

class CheckPendingFees extends Command
{
    protected $signature = 'fees:check-status';

    protected $description = 'Verifica cuotas vencidas, aplica recordatorios preventivos y reenvía avisos de mora recurrente.';

    public function handle(): int
    {
        $stats = PaymentReminderService::checkAndNotifyOverdueAndUpcoming();

        $this->info('Verificación y envío de recordatorios completado.');
        $this->line("Marcadas vencidas: {$stats['marked_overdue']}");
        $this->line("Avisos iniciales de mora: {$stats['overdue_notified']}");
        $this->line("Recordatorios recurrentes de mora: {$stats['recurring_overdue_notified']}");
        $this->line("Recordatorios preventivos: {$stats['upcoming_notified']}");

        if ($stats['errors'] > 0) {
            $this->warn("Errores de entrega de correo registrados en logs: {$stats['errors']}");
        }

        return self::SUCCESS;
    }
}
