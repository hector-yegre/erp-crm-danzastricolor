<?php

namespace App\Console\Commands;

use App\Services\StudentFeesService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateMonthlyFees extends Command
{
    protected $signature = 'fees:generate-monthly
        {--period= : Período a generar en formato YYYY-MM (por defecto el mes actual)}
        {--dry-run : Simula la corrida sin escribir nada}';

    protected $description = 'Genera las cuotas mensuales del período para todos los estudiantes activos (idempotente).';

    public function handle(): int
    {
        $period = $this->option('period') ?: Carbon::today()->format('Y-m');

        if (! StudentFeesService::isValidPeriod($period)) {
            $this->error('Período inválido. Usa el formato YYYY-MM (ej: 2026-09).');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $result = StudentFeesService::generateForPeriod($period, $dryRun);

        if ($result['total_students'] === 0) {
            $this->warn("No hay estudiantes activos para el período {$period}.");

            return self::SUCCESS;
        }

        $this->info("Período {$result['period']} · Vencimiento base {$result['due_date']->format('d/m/Y')}");
        if ($dryRun) {
            $this->line('Modo simulación (--dry-run): no se escribió nada.');
        }
        $this->line("Cuotas nuevas: {$result['created']}");
        $this->line("Cuotas ya existentes (omitidas): {$result['existing']}");
        $this->line("Beca/exoneración (cuotas marcadas sin cargo): {$result['exonerated']}");

        if ($result['skipped'] !== []) {
            $this->table(
                ['Estudiante', 'Reglas vigentes', 'Motivo'],
                $result['skipped'],
            );
            $this->warn(count($result['skipped']).' estudiante(s) omitido(s). Define el monto mensual y vuelve a ejecutar.');
        }

        return self::SUCCESS;
    }
}
