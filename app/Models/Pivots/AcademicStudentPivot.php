<?php

namespace App\Models\Pivots;

use App\Events\StudentPromoted;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivote academic_student con eventos de dominio.
 * Al crearse una fila 'active' se anuncia el avance de nivel (StudentPromoted).
 */
class AcademicStudentPivot extends Pivot
{
    protected $table = 'academic_student';

    protected static function booted(): void
    {
        static::created(function (self $pivot) {
            if ($pivot->status === 'active') {
                event(new StudentPromoted(
                    studentId: (int) $pivot->student_id,
                    academicLevelId: (int) $pivot->academic_level_id,
                ));
            }
        });
    }
}
