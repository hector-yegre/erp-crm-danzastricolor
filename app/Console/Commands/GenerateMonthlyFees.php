<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Models\StudentFee;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateMonthlyFees extends Command
{
    protected $signature = 'fees:generate-monthly
        {--period= : Período a generar en formato YYYY-MM (por defecto el mes actual)}
        {--dry-run : Simula la corrida sin escribir nada}';

    protected $description = 'Genera las cuotas mensuales del período para estudiantes con nivel académico activo (idempotente).';

    public function handle(): int
    {
        $period = $this->option('period') ?: Carbon::today()->format('Y-m');

        if (! preg_match('/^\d{4}-\d{2}$/', $period) || ! checkdate((int) substr($period, 5, 2), 1, (int) substr($period, 0, 4))) {
            $this->error('Período inválido. Usa el formato YYYY-MM (ej: 2026-09).');

            return self::FAILURE;
        }

        // Regla de negocio cerrada con el cliente: las cuotas vencen el día 10.
        $dueDate = Carbon::createFromFormat('Y-m-d', $period.'-01')->day(10)->toDateString();
        $dryRun = (bool) $this->option('dry-run');

        $students = Student::query()
            ->where('status', 'active')
            // Nota: dentro de whereHas el closure es un builder normal del modelo
            // relacionado; wherePivot() no aplica aquí y se resuelve con la tabla pivote.
            ->whereHas('academicLevels', fn ($q) => $q->where('academic_student.status', 'active'))
            ->with('academicLevels')
            ->get();

        if ($students->isEmpty()) {
            $this->warn("No hay estudiantes activos con nivel académico activo para el período {$period}.");

            return self::SUCCESS;
        }

        $created = 0;
        $existing = 0;
        $skipped = [];

        foreach ($students as $student) {
            $level = $student->academicLevels->firstWhere('pivot.status', 'active');

            if (! $level) {
                continue;
            }

            // Regla de negocio: nivel sin precio se omite y se reporta para revisión.
            if ($level->price === null) {
                $skipped[] = [
                    $student->first_name.' '.$student->last_name,
                    $level->name,
                    'Sin precio definido en el nivel',
                ];

                continue;
            }

            if ($dryRun) {
                StudentFee::where('student_id', $student->id)->where('period', $period)->exists()
                    ? $existing++
                    : $created++;

                continue;
            }

            // firstOrCreate + índice único (student_id, period): re-ejecutar nunca duplica
            // ni pisa cuotas ya existentes (ej. la primera cuota creada en la inscripción).
            $fee = StudentFee::firstOrCreate(
                ['student_id' => $student->id, 'period' => $period],
                [
                    'academic_level_id' => $level->id,
                    'amount' => $level->price,
                    'due_date' => $dueDate,
                    'status' => 'pending',
                ],
            );

            $fee->wasRecentlyCreated ? $created++ : $existing++;
        }

        $this->info("Período {$period} · Vencimiento {$dueDate}");
        $dryRun ? $this->line('Modo simulación (--dry-run): no se escribió nada.') : null;
        $this->line("Cuotas nuevas: {$created}");
        $this->line("Cuotas ya existentes (omitidas): {$existing}");

        if ($skipped !== []) {
            $this->table(
                ['Estudiante', 'Nivel académico', 'Motivo'],
                $skipped,
            );
            $this->warn(count($skipped).' estudiante(s) omitido(s). Define el precio del nivel y vuelve a ejecutar.');
        }

        return self::SUCCESS;
    }
}
