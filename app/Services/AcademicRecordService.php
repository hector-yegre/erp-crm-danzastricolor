<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\LevelHistoryStatus;
use App\Models\CourseClassStudent;
use App\Models\Settings;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Construye el expediente consolidado (Récord Académico) de un estudiante:
 * datos generales, trayectoria de niveles académicos e historial completo de
 * clases (vigentes, transferidas, finalizadas y retiradas) con docentes.
 */
class AcademicRecordService
{
    /**
     * @return array{
     *     student: Student,
     *     settings: Settings,
     *     current_level: ?string,
     *     levels: Collection<int, array<string, mixed>>,
     *     enrollments: Collection<int, array<string, mixed>>,
     *     stats: array{
     *         levels_count: int,
     *         active_classes_count: int,
     *         transferred_classes_count: int,
     *         finished_classes_count: int,
     *         dropped_classes_count: int,
     *         total_enrollments_count: int
     *     },
     *     generated_at: Carbon
     * }
     */
    public static function build(Student $student): array
    {
        $student->loadMissing(['representative', 'representatives', 'user']);

        $levelRows = DB::table('academic_student as as_piv')
            ->join('academic_levels as al', 'al.id', '=', 'as_piv.academic_level_id')
            ->leftJoin('users as u', 'u.id', '=', 'as_piv.user_id')
            ->where('as_piv.student_id', $student->id)
            ->orderByDesc('as_piv.started_at')
            ->orderByDesc('as_piv.id')
            ->select([
                'as_piv.id',
                'al.name as level_name',
                'al.hierarchy',
                'as_piv.status',
                'as_piv.started_at',
                'as_piv.finished_at',
                'u.name as assigned_by',
            ])
            ->get();

        $levels = $levelRows->map(function (object $row): array {
            $statusEnum = LevelHistoryStatus::tryFrom((string) $row->status);

            return [
                'id' => $row->id,
                'name' => $row->level_name,
                'hierarchy' => $row->hierarchy,
                'status' => (string) $row->status,
                'status_label' => $statusEnum?->getLabel() ?? (string) $row->status,
                'started_at' => $row->started_at ? Carbon::parse($row->started_at)->format('d/m/Y') : '—',
                'finished_at' => $row->finished_at
                    ? Carbon::parse($row->finished_at)->format('d/m/Y')
                    : ($row->status === 'active' ? 'En curso' : '—'),
                'assigned_by' => $row->assigned_by ?? 'Sistema',
            ];
        });

        $currentLevel = $levels->firstWhere('status', 'active')['name'] ?? null;

        $enrollmentModels = CourseClassStudent::query()
            ->where('student_id', $student->id)
            ->with(['courseClass.activeTeachers', 'academicLevel'])
            ->orderByDesc('is_active')
            ->orderByDesc('enrolled_at')
            ->orderByDesc('id')
            ->get();

        $enrollments = $enrollmentModels->map(function (CourseClassStudent $enrollment): array {
            $class = $enrollment->courseClass;
            $statusEnum = EnrollmentStatus::tryFrom((string) $enrollment->status);
            $teachers = $class?->activeTeachers
                ? $class->activeTeachers->map(fn ($t): string => $t->full_name)->implode(', ')
                : '';

            return [
                'id' => $enrollment->id,
                'class_name' => $class?->name ?? 'Clase eliminada',
                'class_type' => $class?->type === 'temporary' ? 'Eventual' : 'Frecuente',
                'level_name' => $enrollment->academicLevel?->name ?? '—',
                'teachers' => $teachers !== '' ? $teachers : 'Por asignar',
                'status' => (string) $enrollment->status,
                'status_label' => $statusEnum?->getLabel() ?? (string) $enrollment->status,
                'is_active' => (bool) $enrollment->is_active,
                'exonerated' => (bool) $enrollment->exonerated,
                'exoneration_reason' => $enrollment->exoneration_reason,
                'enrolled_at' => $enrollment->enrolled_at?->format('d/m/Y') ?? '—',
                'finished_at' => $enrollment->finished_at
                    ? $enrollment->finished_at->format('d/m/Y')
                    : ($enrollment->is_active ? 'En curso' : '—'),
            ];
        });

        $stats = [
            'levels_count' => $levels->count(),
            'active_classes_count' => $enrollments->where('is_active', true)->count(),
            'transferred_classes_count' => $enrollments->where('status', EnrollmentStatus::Transferred->value)->count(),
            'finished_classes_count' => $enrollments->where('status', EnrollmentStatus::Finished->value)->count(),
            'dropped_classes_count' => $enrollments->where('status', EnrollmentStatus::Dropped->value)->count(),
            'total_enrollments_count' => $enrollments->count(),
        ];

        return [
            'student' => $student,
            'settings' => Settings::instance(),
            'current_level' => $currentLevel,
            'levels' => $levels,
            'enrollments' => $enrollments,
            'stats' => $stats,
            'generated_at' => now(),
        ];
    }
}
