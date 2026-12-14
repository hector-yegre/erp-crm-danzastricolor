<?php

namespace App\Services;

use App\Models\Settings;
use App\Models\Student;
use App\Models\StudentFee;
use Carbon\Carbon;
use InvalidArgumentException;

/**
 * Lógica única de generación y mantenimiento del calendario de mensualidades.
 *
 * Precedencia del monto: acuerdo del estudiante (students.monthly_amount)
 * > mensualidad por defecto de Configuración (settings.default_monthly_fee).
 *
 * El día de vencimiento usa el día de cobro del estudiante si se definió,
 * si no el parametrizado en Configuración (settings.default_fee_due_day).
 *
 * Los días de gracia y el recargo (%) se precargan (instantánea) en cada
 * cuota al crearla para que el historial refleje las reglas vigentes.
 */
class StudentFeesService
{
    public static function defaultMonthlyAmount(): float
    {
        return (float) (Settings::instance()->default_monthly_fee ?? 0);
    }

    /**
     * Monto mensual efectivo de un estudiante (USD).
     */
    public static function monthlyAmount(?Student $student = null): float
    {
        if ($student && (float) ($student->monthly_amount ?? 0) > 0) {
            return (float) $student->monthly_amount;
        }

        return self::defaultMonthlyAmount();
    }

    /**
     * Día de vencimiento efectivo (1-28).
     */
    public static function dueDay(?Student $student = null): int
    {
        $day = (int) ($student?->payment_due_day ?: (int) (Settings::instance()->default_fee_due_day ?? 10));

        return max(1, min(28, $day));
    }

    /**
     * Fecha de vencimiento de un período, respetando el día efectivo y sin
     * desbordar meses cortos (ej. día 31 sobre febrero).
     */
    public static function resolveDueDate(?Student $student, string $period): Carbon
    {
        $base = Carbon::createFromFormat('Y-m-d', $period.'-01');
        $day = min(self::dueDay($student), $base->daysInMonth);

        return $base->copy()->day($day);
    }

    public static function graceDays(): int
    {
        return (int) (Settings::instance()->grace_days ?? 0);
    }

    public static function lateFeePercent(): float
    {
        return (float) (Settings::instance()->late_fee_percent ?? 0);
    }

    public static function reminderDaysBefore(): int
    {
        return max(0, (int) (Settings::instance()->reminder_days_before ?? 3));
    }

    public static function overdueReminderIntervalDays(): int
    {
        return max(0, (int) (Settings::instance()->overdue_reminder_interval_days ?? 7));
    }

    public static function isValidPeriod(string $period): bool
    {
        if (preg_match('/^\d{4}-\d{2}$/', $period) !== 1) {
            return false;
        }

        return checkdate((int) substr($period, 5, 2), 1, (int) substr($period, 0, 4));
    }

    /**
     * Motivo vigente de la beca/exoneración (inscripción activa exonerada más reciente).
     */
    public static function exonerationReason(Student $student): ?string
    {
        return $student->courseClasses()
            ->wherePivot('is_active', true)
            ->wherePivot('exonerated', true)
            ->orderByDesc('course_class_students.updated_at')
            ->first()?->pivot?->exoneration_reason;
    }

    /**
     * Reconciliación del calendario de cuotas con la beca/exoneración vigente.
     *
     * - Si el estudiante tiene una inscripción activa exonerada: las cuotas
     *   PENDIENTES quedan marcadas como exoneradas (sin perder historial).
     * - Si ya no está exonerado: SOLO se des-exoneran cuotas del período actual
     *   en adelante (NUNCA meses históricos pasados que estuvieron becados).
     */
    public static function syncExoneration(Student $student, ?string $fromPeriod = null): void
    {
        $exonerated = $student->hasActiveExoneratedEnrollment();
        $reason = $exonerated ? self::exonerationReason($student) : null;
        $currentPeriod = $fromPeriod ?? now()->format('Y-m');

        StudentFee::query()
            ->where('student_id', $student->id)
            ->where('exonerated', ! $exonerated)
            ->when($exonerated, fn ($q) => $q->where('status', 'pending'))
            ->when(! $exonerated, fn ($q) => $q
                ->where('period', '>=', $currentPeriod)
                ->where('status', '!=', 'paid'))
            ->update([
                'exonerated' => $exonerated,
                'exoneration_reason' => $exonerated ? $reason : null,
            ]);
    }

    /**
     * Crea (idempotente) la cuota de un período para el estudiante usando las
     * reglas vigentes. Re-ejecutar nunca duplica gracias al índice único
     * (student_id, period) y no pisa cuotas ya existentes.
     */
    public static function ensureForPeriod(Student $student, string $period): StudentFee
    {
        $exonerated = $student->hasActiveExoneratedEnrollment();
        $activeLevelId = $student->relationLoaded('academicLevels')
            ? $student->academicLevels->firstWhere('pivot.status', 'active')?->id
            : $student->currentAcademicLevel()->value('academic_levels.id');

        return StudentFee::firstOrCreate(
            ['student_id' => $student->id, 'period' => $period],
            [
                'academic_level_id' => $activeLevelId,
                'amount' => self::monthlyAmount($student),
                'due_date' => self::resolveDueDate($student, $period),
                'grace_days' => self::graceDays(),
                'late_fee_percent' => self::lateFeePercent(),
                'exonerated' => $exonerated,
                'exoneration_reason' => $exonerated ? self::exonerationReason($student) : null,
                'status' => 'pending',
            ],
        );
    }

    /**
     * Genera las cuotas del período indicado para todos los estudiantes activos
     * (tengan o no un nivel académico asignado). En modo $dryRun = true NO
     * realiza ninguna escritura en base de datos.
     *
     * @return array{
     *     period: string,
     *     due_date: Carbon,
     *     dry_run: bool,
     *     total_students: int,
     *     created: int,
     *     existing: int,
     *     exonerated: int,
     *     skipped: array<int, array{0: string, 1: string, 2: string}>
     * }
     */
    public static function generateForPeriod(string $period, bool $dryRun = false): array
    {
        if (! self::isValidPeriod($period)) {
            throw new InvalidArgumentException("Período inválido: {$period}. Usa el formato YYYY-MM.");
        }

        $dueDate = self::resolveDueDate(null, $period);

        $students = Student::query()
            ->where('status', 'active')
            ->with('academicLevels')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $created = 0;
        $existing = 0;
        $exoneratedCount = 0;
        $skipped = [];

        foreach ($students as $student) {
            $amount = self::monthlyAmount($student);

            if ($amount <= 0) {
                $skipped[] = [
                    $student->full_name,
                    'Día '.self::dueDay($student).' · '.self::graceDays().'g '.self::lateFeePercent().'%',
                    'Sin monto mensual definido (estudiante ni Configuración)',
                ];

                continue;
            }

            $isExonerated = $student->hasActiveExoneratedEnrollment();

            if ($isExonerated) {
                $exoneratedCount++;
            }

            if ($dryRun) {
                StudentFee::where('student_id', $student->id)
                    ->where('period', $period)
                    ->exists()
                    ? $existing++
                    : $created++;

                continue;
            }

            // Sincroniza becas solo cuando efectivamente escribimos en BD.
            self::syncExoneration($student);

            $fee = self::ensureForPeriod($student, $period);
            $fee->wasRecentlyCreated ? $created++ : $existing++;
        }

        return [
            'period' => $period,
            'due_date' => $dueDate,
            'dry_run' => $dryRun,
            'total_students' => $students->count(),
            'created' => $created,
            'existing' => $existing,
            'exonerated' => $exoneratedCount,
            'skipped' => $skipped,
        ];
    }
}
