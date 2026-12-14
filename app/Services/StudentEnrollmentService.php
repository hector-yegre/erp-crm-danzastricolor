<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Models\CourseClass;
use App\Models\CourseClassStudent;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Servicio único del núcleo académico para inscripciones, transferencias
 * ("Cambiar de Clase"), finalización y retiro de estudiantes en clases.
 *
 * Garantiza:
 * - Múltiples clases activas simultáneas por estudiante (la escuela decide cuándo finaliza cada una).
 * - Sincronización estricta entre status (`active|transferred|finished|dropped`), `is_active` y `finished_at`.
 * - Control de cupos (`capacity`) con override explícito exclusivo para `root`/`admin`.
 * - Transferencia atómica preservando íntegro el historial en `course_class_students`.
 * - Recálculo automático de exoneración/beca y costos adicionales de clases eventuales.
 */
class StudentEnrollmentService
{
    public static function activeEnrollmentCount(CourseClass $class): int
    {
        return CourseClassStudent::query()
            ->where('course_class_id', $class->id)
            ->where('is_active', true)
            ->count();
    }

    public static function availableSeats(CourseClass $class): int
    {
        if ((int) $class->capacity <= 0) {
            return PHP_INT_MAX;
        }

        return max(0, (int) $class->capacity - self::activeEnrollmentCount($class));
    }

    public static function classOptionLabel(CourseClass $class, ?int $activeCount = null): string
    {
        $count = $activeCount ?? self::activeEnrollmentCount($class);
        $capacity = (int) $class->capacity;

        if ($capacity <= 0) {
            return "{$class->name} ({$count} activos)";
        }

        $suffix = $count >= $capacity
            ? "{$count}/{$capacity} · LLENA"
            : "{$count}/{$capacity} cupos";

        return "{$class->name} ({$suffix})";
    }

    /**
     * Opciones formateadas de clases activas con sus cupos actuales [id => label].
     *
     * @return array<int, string>
     */
    public static function activeClassOptions(?int $excludeClassId = null): array
    {
        $counts = CourseClassStudent::query()
            ->where('is_active', true)
            ->selectRaw('course_class_id, COUNT(*) as total')
            ->groupBy('course_class_id')
            ->pluck('total', 'course_class_id');

        return CourseClass::query()
            ->where('is_active', true)
            ->when($excludeClassId !== null, fn ($q) => $q->where('id', '!=', $excludeClassId))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (CourseClass $class): array => [
                $class->id => self::classOptionLabel($class, (int) ($counts[$class->id] ?? 0)),
            ])
            ->all();
    }

    /**
     * Inscribe un estudiante en una clase (permite múltiples clases activas distintas).
     *
     * @param  array<string, mixed>  $attrs
     */
    public static function enroll(
        Student $student,
        CourseClass $class,
        array $attrs = [],
        bool $allowOvercapacity = false,
        bool $notify = true,
        ?User $actor = null,
    ): CourseClassStudent {
        $actor ??= auth()->user();

        $status = self::normalizeStatus($attrs['status'] ?? EnrollmentStatus::Active->value);
        $isActive = $status === EnrollmentStatus::Active->value;

        $enrollment = DB::transaction(function () use ($student, $class, $attrs, $status, $isActive, $allowOvercapacity, $actor): CourseClassStudent {
            if ($isActive) {
                $alreadyActive = CourseClassStudent::query()
                    ->where('course_class_id', $class->id)
                    ->where('student_id', $student->id)
                    ->where('is_active', true)
                    ->exists();

                if ($alreadyActive) {
                    throw new DomainException("{$student->full_name} ya tiene una inscripción activa en {$class->name}.");
                }

                self::assertCapacity($class, $allowOvercapacity, $actor);
            }

            $academicLevelId = $attrs['academic_level']
                ?? $student->currentAcademicLevel()->value('academic_levels.id');

            $exonerated = (bool) ($attrs['exonerated'] ?? false);
            $enrolledAt = ! empty($attrs['enrolled_at'])
                ? Carbon::parse($attrs['enrolled_at'])->toDateString()
                : now()->toDateString();

            $finishedAt = $isActive
                ? null
                : (! empty($attrs['finished_at'])
                    ? Carbon::parse($attrs['finished_at'])->toDateString()
                    : now()->toDateString());

            $created = CourseClassStudent::create([
                'course_class_id' => $class->id,
                'student_id' => $student->id,
                'academic_level' => $academicLevelId,
                'user_id' => $attrs['user_id'] ?? $actor?->id ?? User::query()->value('id'),
                'status' => $status,
                'is_active' => $isActive,
                'exonerated' => $exonerated,
                'exoneration_reason' => $exonerated ? ($attrs['exoneration_reason'] ?? null) : null,
                'enrolled_at' => $enrolledAt,
                'finished_at' => $finishedAt,
            ]);

            StudentFeesService::syncExoneration($student);
            CourseClassPaymentService::sync($student, $class);

            return $created;
        });

        if ($notify) {
            $student->notifyUser('class_assigned', [
                'class_name' => $class->name,
            ]);
        }

        return $enrollment;
    }

    /**
     * Cambia atómicamente una inscripción activa hacia otra clase destino,
     * preservando ambas filas en el historial (`transferred` → `active`) sin
     * alterar otras clases activas paralelas del estudiante.
     *
     * @param  array<string, mixed>  $attrs
     */
    public static function transfer(
        CourseClassStudent $origin,
        CourseClass $targetClass,
        array $attrs = [],
        bool $allowOvercapacity = false,
        ?User $actor = null,
    ): CourseClassStudent {
        $actor ??= auth()->user();

        if (! $origin->is_active || $origin->status !== EnrollmentStatus::Active->value) {
            throw new DomainException('Solo se puede transferir una inscripción que esté activa.');
        }

        if ((int) $origin->course_class_id === (int) $targetClass->id) {
            throw new DomainException('La clase destino debe ser distinta a la clase actual.');
        }

        $origin->loadMissing(['student', 'courseClass']);
        $student = $origin->student;
        $originClass = $origin->courseClass;

        if (! $student || ! $originClass) {
            throw new DomainException('La inscripción origen no tiene estudiante o clase válidos.');
        }

        $destination = DB::transaction(function () use ($origin, $student, $originClass, $targetClass, $attrs, $allowOvercapacity, $actor): CourseClassStudent {
            $alreadyInTarget = CourseClassStudent::query()
                ->where('course_class_id', $targetClass->id)
                ->where('student_id', $student->id)
                ->where('is_active', true)
                ->exists();

            if ($alreadyInTarget) {
                throw new DomainException("{$student->full_name} ya tiene una inscripción activa en {$targetClass->name}.");
            }

            self::assertCapacity($targetClass, $allowOvercapacity, $actor);

            $transferDate = ! empty($attrs['transfer_date'])
                ? Carbon::parse($attrs['transfer_date'])->toDateString()
                : now()->toDateString();

            // 1. Cancelar pago pendiente (no aprobado) de la clase origen si existía.
            CourseClassPaymentService::cancelPendingForEnrollment((int) $origin->id);

            // 2. Cerrar la inscripción origen preservando su historial.
            $origin->update([
                'status' => EnrollmentStatus::Transferred->value,
                'is_active' => false,
                'finished_at' => $transferDate,
            ]);

            // 3. Crear la nueva inscripción en la clase destino (hereda beca/nivel editables).
            $exonerated = array_key_exists('exonerated', $attrs)
                ? (bool) $attrs['exonerated']
                : (bool) $origin->exonerated;

            $exonerationReason = $exonerated
                ? ($attrs['exoneration_reason'] ?? $origin->exoneration_reason)
                : null;

            $academicLevelId = array_key_exists('academic_level', $attrs)
                ? $attrs['academic_level']
                : ($origin->academic_level ?? $student->currentAcademicLevel()->value('academic_levels.id'));

            $created = CourseClassStudent::create([
                'course_class_id' => $targetClass->id,
                'student_id' => $student->id,
                'academic_level' => $academicLevelId,
                'user_id' => $actor?->id ?? $origin->user_id,
                'status' => EnrollmentStatus::Active->value,
                'is_active' => true,
                'exonerated' => $exonerated,
                'exoneration_reason' => $exonerationReason,
                'enrolled_at' => $transferDate,
                'finished_at' => null,
            ]);

            StudentFeesService::syncExoneration($student);
            CourseClassPaymentService::sync($student, $targetClass);

            return $created;
        });

        $student->notifyUser('class_transferred', [
            'from_class_name' => $originClass->name,
            'class_name' => $targetClass->name,
        ]);

        return $destination;
    }

    /**
     * Finaliza o retira una inscripción sin borrar su registro histórico.
     */
    public static function close(
        CourseClassStudent $enrollment,
        EnrollmentStatus $status,
        ?string $finishedAt = null,
        bool $notify = true,
    ): CourseClassStudent {
        if ($status === EnrollmentStatus::Active) {
            throw new DomainException('Usa update() para reactivar una inscripción, no close().');
        }

        $enrollment->loadMissing(['student', 'courseClass']);
        $student = $enrollment->student;
        $class = $enrollment->courseClass;

        DB::transaction(function () use ($enrollment, $student, $status, $finishedAt): void {
            CourseClassPaymentService::cancelPendingForEnrollment((int) $enrollment->id);

            $enrollment->update([
                'status' => $status->value,
                'is_active' => false,
                'finished_at' => $finishedAt
                    ? Carbon::parse($finishedAt)->toDateString()
                    : now()->toDateString(),
            ]);

            if ($student) {
                StudentFeesService::syncExoneration($student);
            }
        });

        if ($notify && $student && $class) {
            $student->notifyUser(
                $status === EnrollmentStatus::Dropped ? 'class_removed' : 'class_updated',
                ['class_name' => $class->name],
            );
        }

        return $enrollment->refresh();
    }

    /**
     * Actualiza una inscripción garantizando sincronización estricta `status ↔ is_active`
     * y recalculando becas y costos adicionales.
     *
     * @param  array<string, mixed>  $attrs
     */
    public static function update(
        CourseClassStudent $enrollment,
        array $attrs,
        bool $allowOvercapacity = false,
        ?User $actor = null,
    ): CourseClassStudent {
        $actor ??= auth()->user();
        $enrollment->loadMissing(['student', 'courseClass']);
        $student = $enrollment->student;
        $class = $enrollment->courseClass;

        $status = self::normalizeStatus($attrs['status'] ?? $enrollment->status);
        $isActive = $status === EnrollmentStatus::Active->value;
        $becomingActive = $isActive && ! $enrollment->is_active;

        DB::transaction(function () use ($enrollment, $student, $class, $attrs, $status, $isActive, $becomingActive, $allowOvercapacity, $actor): void {
            if ($becomingActive && $class && $student) {
                $otherActive = CourseClassStudent::query()
                    ->where('course_class_id', $class->id)
                    ->where('student_id', $student->id)
                    ->where('is_active', true)
                    ->where('id', '!=', $enrollment->id)
                    ->exists();

                if ($otherActive) {
                    throw new DomainException("{$student->full_name} ya tiene otra inscripción activa en {$class->name}.");
                }

                self::assertCapacity($class, $allowOvercapacity, $actor);
            }

            $exonerated = array_key_exists('exonerated', $attrs)
                ? (bool) $attrs['exonerated']
                : (bool) $enrollment->exonerated;

            $finishedAt = $isActive
                ? null
                : (! empty($attrs['finished_at'])
                    ? Carbon::parse($attrs['finished_at'])->toDateString()
                    : ($enrollment->finished_at?->toDateString() ?? now()->toDateString()));

            $enrollment->update([
                'academic_level' => array_key_exists('academic_level', $attrs) ? $attrs['academic_level'] : $enrollment->academic_level,
                'status' => $status,
                'is_active' => $isActive,
                'enrolled_at' => ! empty($attrs['enrolled_at'])
                    ? Carbon::parse($attrs['enrolled_at'])->toDateString()
                    : $enrollment->enrolled_at?->toDateString(),
                'finished_at' => $finishedAt,
                'exonerated' => $exonerated,
                'exoneration_reason' => $exonerated ? ($attrs['exoneration_reason'] ?? $enrollment->exoneration_reason) : null,
            ]);

            if (! $isActive) {
                CourseClassPaymentService::cancelPendingForEnrollment((int) $enrollment->id);
            }

            if ($student) {
                StudentFeesService::syncExoneration($student);
            }

            if ($student && $class) {
                CourseClassPaymentService::sync($student, $class);
            }
        });

        if ($student && $class) {
            $student->notifyUser('class_updated', [
                'class_name' => $class->name,
            ]);
        }

        return $enrollment->refresh();
    }

    private static function assertCapacity(CourseClass $class, bool $allowOvercapacity, ?User $actor): void
    {
        $capacity = (int) $class->capacity;

        if ($capacity <= 0) {
            return;
        }

        $activeCount = self::activeEnrollmentCount($class);

        if ($activeCount < $capacity) {
            return;
        }

        if ($allowOvercapacity) {
            if ($actor !== null && ! $actor->isAdminOrRoot()) {
                throw new DomainException('Solo un administrador o root puede autorizar el sobre-cupo en una clase llena.');
            }

            return;
        }

        throw new DomainException("La clase {$class->name} alcanzó su capacidad máxima ({$activeCount}/{$capacity}).");
    }

    private static function normalizeStatus(mixed $status): string
    {
        if ($status instanceof \BackedEnum) {
            return (string) $status->value;
        }

        return (string) ($status ?: EnrollmentStatus::Active->value);
    }
}
